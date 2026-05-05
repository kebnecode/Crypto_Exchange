<?php
namespace CryptoExchange\Models;

use CryptoExchange\Core\Database;

class Wallet {
    public static function getBalance($userId, $currencyId) {
        $db = Database::getInstance();
        
        $wallet = $db->fetch("
            SELECT * FROM user_wallets
            WHERE user_id = ? AND currency_id = ?
        ", [$userId, $currencyId]);
        
        if (!$wallet) {
            $walletId = self::createWallet($userId, $currencyId);
            $wallet = $db->fetch("SELECT * FROM user_wallets WHERE id = ?", [$walletId]);
        }
        
        return $wallet;
    }
    
    public static function createWallet($userId, $currencyId) {
        $db = Database::getInstance();
        
        return $db->insert('user_wallets', [
            'user_id' => $userId,
            'currency_id' => $currencyId,
            'balance' => 0,
            'frozen_balance' => 0
        ]);
    }
    
    public static function addBalance($userId, $currencyId, $amount) {
        $db = Database::getInstance();
        
        $wallet = self::getBalance($userId, $currencyId);
        
        return $db->update('user_wallets', [
            'balance' => $wallet['balance'] + $amount
        ], 'user_id = ? AND currency_id = ?', [$userId, $currencyId]);
    }
    
    public static function subtractBalance($userId, $currencyId, $amount) {
        $db = Database::getInstance();
        
        $wallet = self::getBalance($userId, $currencyId);
        
        if ($wallet['balance'] < $amount) {
            throw new \Exception('Insufficient balance');
        }
        
        return $db->update('user_wallets', [
            'balance' => $wallet['balance'] - $amount
        ], 'user_id = ? AND currency_id = ?', [$userId, $currencyId]);
    }
    
    public static function freezeBalance($userId, $currencyId, $amount) {
        $db = Database::getInstance();
        
        $wallet = self::getBalance($userId, $currencyId);
        
        if ($wallet['balance'] < $amount) {
            throw new \Exception('Insufficient balance to freeze');
        }
        
        return $db->update('user_wallets', [
            'balance' => $wallet['balance'] - $amount,
            'frozen_balance' => $wallet['frozen_balance'] + $amount
        ], 'user_id = ? AND currency_id = ?', [$userId, $currencyId]);
    }
    
    public static function unfreezeBalance($userId, $currencyId, $amount) {
        $db = Database::getInstance();
        
        $wallet = self::getBalance($userId, $currencyId);
        
        if ($wallet['frozen_balance'] < $amount) {
            throw new \Exception('Insufficient frozen balance');
        }
        
        return $db->update('user_wallets', [
            'balance' => $wallet['balance'] + $amount,
            'frozen_balance' => $wallet['frozen_balance'] - $amount
        ], 'user_id = ? AND currency_id = ?', [$userId, $currencyId]);
    }
    
    public static function getUserWallets($userId) {
        $db = Database::getInstance();
        
        return $db->fetchAll("
            SELECT uw.*, c.symbol, c.name, c.decimal_places, c.icon_url
            FROM user_wallets uw
            JOIN cryptocurrencies c ON uw.currency_id = c.id
            WHERE uw.user_id = ?
            ORDER BY c.symbol ASC
        ", [$userId]);
    }
    
    public static function getTotalBalance($userId, $currencyId = null) {
        $db = Database::getInstance();
        
        if ($currencyId) {
            $wallet = self::getBalance($userId, $currencyId);
            return $wallet['balance'] + $wallet['frozen_balance'];
        }
        
        $wallets = self::getUserWallets($userId);
        $total = 0;
        
        foreach ($wallets as $wallet) {
            $total += $wallet['balance'] + $wallet['frozen_balance'];
        }
        
        return $total;
    }
    
    public static function transfer($fromUserId, $toUserId, $currencyId, $amount) {
        $db = Database::getInstance();
        
        $db->beginTransaction();
        
        try {
            self::subtractBalance($fromUserId, $currencyId, $amount);
            self::addBalance($toUserId, $currencyId, $amount);
            
            $db->commit();
            
            return true;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }
    
    public static function getDepositAddress($userId, $currencyId) {
        $db = Database::getInstance();
        
        $wallet = self::getBalance($userId, $currencyId);
        
        if (!$wallet['address']) {
            $address = self::generateAddress($currencyId);
            
            $db->update('user_wallets', [
                'address' => $address
            ], 'user_id = ? AND currency_id = ?', [$userId, $currencyId]);
            
            $wallet['address'] = $address;
        }
        
        return $wallet['address'];
    }
    
    private static function generateAddress($currencyId) {
        $currency = $db->fetch("SELECT * FROM cryptocurrencies WHERE id = ?", [$currencyId]);
        
        switch ($currency['symbol']) {
            case 'BTC':
                return 'bc1' . substr(md5(uniqid()), 0, 32);
            case 'ETH':
                return '0x' . substr(md5(uniqid()), 0, 40);
            case 'USDT':
                return '0x' . substr(md5(uniqid()), 0, 40);
            default:
                return substr(md5(uniqid()), 0, 34);
        }
    }
    
    public static function processDeposit($userId, $currencyId, $amount, $txHash, $fromAddress) {
        $db = Database::getInstance();
        
        $depositId = $db->insert('deposits', [
            'user_id' => $userId,
            'currency_id' => $currencyId,
            'amount' => $amount,
            'tx_hash' => $txHash,
            'from_address' => $fromAddress,
            'to_address' => self::getDepositAddress($userId, $currencyId),
            'status' => 'pending'
        ]);
        
        return $depositId;
    }
    
    public static function confirmDeposit($depositId) {
        $db = Database::getInstance();
        
        $deposit = $db->fetch("SELECT * FROM deposits WHERE id = ?", [$depositId]);
        
        if ($deposit['status'] === 'completed') {
            return true;
        }
        
        $db->beginTransaction();
        
        try {
            self::addBalance($deposit['user_id'], $deposit['currency_id'], $deposit['amount']);
            
            $db->update('deposits', [
                'status' => 'completed'
            ], 'id = ?', [$depositId]);
            
            $db->commit();
            
            return true;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }
    
    public static function processWithdrawal($userId, $currencyId, $amount, $toAddress) {
        $db = Database::getInstance();
        
        $currency = $db->fetch("SELECT * FROM cryptocurrencies WHERE id = ?", [$currencyId]);
        $fee = $currency['withdrawal_fee'];
        
        if ($amount < $currency['min_withdrawal']) {
            throw new \Exception('Amount below minimum withdrawal');
        }
        
        $totalAmount = $amount + $fee;
        
        $db->beginTransaction();
        
        try {
            self::subtractBalance($userId, $currencyId, $totalAmount);
            
            $withdrawalId = $db->insert('withdrawals', [
                'user_id' => $userId,
                'currency_id' => $currencyId,
                'amount' => $amount,
                'fee' => $fee,
                'to_address' => $toAddress,
                'status' => 'pending'
            ]);
            
            $db->commit();
            
            return $withdrawalId;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }
    
    public static function confirmWithdrawal($withdrawalId, $txHash = null) {
        $db = Database::getInstance();
        
        $updateData = [
            'status' => 'completed'
        ];
        
        if ($txHash) {
            $updateData['tx_hash'] = $txHash;
        }
        
        return $db->update('withdrawals', $updateData, 'id = ?', [$withdrawalId]);
    }
}
