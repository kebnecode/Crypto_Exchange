<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Models\Wallet;
use CryptoExchange\Models\Cryptocurrency;

class WalletController {
    public function getWallets() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $wallets = Wallet::getUserWallets($userId);
        
        echo json_encode([
            'success' => true,
            'data' => $wallets
        ]);
    }
    
    public function getBalance($params) {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $currency = Cryptocurrency::findBySymbol($params['symbol']);
        
        if (!$currency) {
            http_response_code(404);
            echo json_encode(['error' => 'Currency not found']);
            return;
        }
        
        $userId = Auth::user()['id'];
        $balance = Wallet::getBalance($userId, $currency['id']);
        
        echo json_encode([
            'success' => true,
            'data' => $balance
        ]);
    }
    
    public function getDepositAddress($params) {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $currency = Cryptocurrency::findBySymbol($params['symbol']);
        
        if (!$currency) {
            http_response_code(404);
            echo json_encode(['error' => 'Currency not found']);
            return;
        }
        
        $userId = Auth::user()['id'];
        $address = Wallet::getDepositAddress($userId, $currency['id']);
        
        echo json_encode([
            'success' => true,
            'data' => [
                'address' => $address,
                'currency' => $currency['symbol'],
                'network' => $currency['blockchain'] ?? 'Unknown'
            ]
        ]);
    }
    
    public function createDeposit() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $required = ['symbol', 'amount', 'tx_hash', 'from_address'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                http_response_code(400);
                echo json_encode(['error' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        try {
            $currency = Cryptocurrency::findBySymbol($input['symbol']);
            
            if (!$currency) {
                http_response_code(404);
                echo json_encode(['error' => 'Currency not found']);
                return;
            }
            
            $userId = Auth::user()['id'];
            
            $depositId = Wallet::processDeposit(
                $userId,
                $currency['id'],
                $input['amount'],
                $input['tx_hash'],
                $input['from_address']
            );
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'deposit_id' => $depositId,
                    'status' => 'pending'
                ]
            ]);
            
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function createWithdrawal() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $required = ['symbol', 'amount', 'to_address'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                http_response_code(400);
                echo json_encode(['error' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        try {
            $currency = Cryptocurrency::findBySymbol($input['symbol']);
            
            if (!$currency) {
                http_response_code(404);
                echo json_encode(['error' => 'Currency not found']);
                return;
            }
            
            $userId = Auth::user()['id'];
            
            $withdrawalId = Wallet::processWithdrawal(
                $userId,
                $currency['id'],
                $input['amount'],
                $input['to_address']
            );
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'withdrawal_id' => $withdrawalId,
                    'status' => 'pending',
                    'fee' => $currency['withdrawal_fee']
                ]
            ]);
            
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getTransactionHistory() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $type = $_GET['type'] ?? 'all';
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $transactions = [];
        
        if ($type === 'all' || $type === 'deposits') {
            $deposits = $db->fetchAll("
                SELECT d.*, c.symbol, 'deposit' as type
                FROM deposits d
                JOIN cryptocurrencies c ON d.currency_id = c.id
                WHERE d.user_id = ?
                ORDER BY d.created_at DESC
                LIMIT ? OFFSET ?
            ", [$userId, $limit, $offset]);
            
            $transactions = array_merge($transactions, $deposits);
        }
        
        if ($type === 'all' || $type === 'withdrawals') {
            $withdrawals = $db->fetchAll("
                SELECT w.*, c.symbol, 'withdrawal' as type
                FROM withdrawals w
                JOIN cryptocurrencies c ON w.currency_id = c.id
                WHERE w.user_id = ?
                ORDER BY w.created_at DESC
                LIMIT ? OFFSET ?
            ", [$userId, $limit, $offset]);
            
            $transactions = array_merge($transactions, $withdrawals);
        }
        
        if ($type === 'all') {
            usort($transactions, function($a, $b) {
                return strtotime($b['created_at']) - strtotime($a['created_at']);
            });
            
            $transactions = array_slice($transactions, $offset, $limit);
        }
        
        echo json_encode([
            'success' => true,
            'data' => $transactions
        ]);
    }
    
    public function getTotalBalance() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $wallets = Wallet::getUserWallets($userId);
        
        $totalUSD = 0;
        $balances = [];
        
        foreach ($wallets as $wallet) {
            $totalBalance = $wallet['balance'] + $wallet['frozen_balance'];
            $balances[] = [
                'symbol' => $wallet['symbol'],
                'name' => $wallet['name'],
                'balance' => $totalBalance,
                'available' => $wallet['balance'],
                'frozen' => $wallet['frozen_balance']
            ];
            
            // Convert to USD (simplified - in production, use real-time rates)
            if ($wallet['symbol'] === 'USDT') {
                $totalUSD += $totalBalance;
            } elseif ($wallet['symbol'] === 'BTC') {
                $totalUSD += $totalBalance * 45000; // Example rate
            } elseif ($wallet['symbol'] === 'ETH') {
                $totalUSD += $totalBalance * 3000; // Example rate
            }
        }
        
        echo json_encode([
            'success' => true,
            'data' => [
                'balances' => $balances,
                'total_usd' => $totalUSD
            ]
        ]);
    }
}
