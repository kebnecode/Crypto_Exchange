<?php
namespace CryptoExchange\Models;

use CryptoExchange\Core\Database;

class User {
    public static function find($id) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM users WHERE id = ?", [$id]);
    }
    
    public static function findByEmail($email) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM users WHERE email = ?", [$email]);
    }
    
    public static function findByUsername($username) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM users WHERE username = ?", [$username]);
    }
    
    public static function findByReferralCode($code) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM users WHERE referral_code = ?", [$code]);
    }
    
    public static function create($data) {
        $db = Database::getInstance();
        return $db->insert('users', $data);
    }
    
    public static function update($id, $data) {
        $db = Database::getInstance();
        return $db->update('users', $data, 'id = ?', [$id]);
    }
    
    public static function getWallets($userId) {
        $db = Database::getInstance();
        return $db->fetchAll("
            SELECT uw.*, c.symbol, c.name, c.decimal_places 
            FROM user_wallets uw 
            JOIN cryptocurrencies c ON uw.currency_id = c.id 
            WHERE uw.user_id = ?
        ", [$userId]);
    }
    
    public static function getTradingHistory($userId, $limit = 50, $offset = 0) {
        $db = Database::getInstance();
        return $db->fetchAll("
            SELECT t.*, tp.symbol as pair_symbol, 
                   CASE WHEN t.buy_order_id IN (SELECT id FROM orders WHERE user_id = ?) THEN 'buy' ELSE 'sell' END as side
            FROM trades t
            JOIN trading_pairs tp ON t.trading_pair_id = tp.id
            WHERE t.buy_order_id IN (SELECT id FROM orders WHERE user_id = ?) 
               OR t.sell_order_id IN (SELECT id FROM orders WHERE user_id = ?)
            ORDER BY t.created_at DESC
            LIMIT ? OFFSET ?
        ", [$userId, $userId, $userId, $limit, $offset]);
    }
    
    public static function getOrders($userId, $status = null, $limit = 50, $offset = 0) {
        $db = Database::getInstance();
        $sql = "
            SELECT o.*, tp.symbol as pair_symbol 
            FROM orders o
            JOIN trading_pairs tp ON o.trading_pair_id = tp.id
            WHERE o.user_id = ?
        ";
        $params = [$userId];
        
        if ($status) {
            $sql .= " AND o.status = ?";
            $params[] = $status;
        }
        
        $sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        return $db->fetchAll($sql, $params);
    }
    
    public static function getReferralStats($userId) {
        $db = Database::getInstance();
        
        $referrals = $db->fetchAll("
            SELECT u.id, u.username, u.email, u.created_at,
                   (SELECT COUNT(*) FROM referral_rewards rr WHERE rr.referred_user_id = u.id AND rr.status = 'paid') as rewards_paid
            FROM users u 
            WHERE u.referred_by = ?
            ORDER BY u.created_at DESC
        ", [$userId]);
        
        $totalRewards = $db->fetch("
            SELECT COALESCE(SUM(reward_amount), 0) as total
            FROM referral_rewards 
            WHERE referrer_id = ? AND status = 'paid'
        ", [$userId]);
        
        return [
            'referrals' => $referrals,
            'total_rewards' => $totalRewards['total'],
            'referral_count' => count($referrals)
        ];
    }
    
    public static function updateProfile($userId, $data) {
        $allowedFields = ['username', 'email'];
        $updateData = [];
        
        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $updateData[$field] = $data[$field];
            }
        }
        
        if (empty($updateData)) {
            return false;
        }
        
        return self::update($userId, $updateData);
    }
    
    public static function changePassword($userId, $oldPassword, $newPassword) {
        $user = self::find($userId);
        
        if (!password_verify($oldPassword, $user['password_hash'])) {
            return false;
        }
        
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        return self::update($userId, ['password_hash' => $passwordHash]);
    }
    
    public static function enable2FA($userId, $secret) {
        return self::update($userId, [
            'two_factor_secret' => $secret,
            'two_factor_enabled' => true
        ]);
    }
    
    public static function disable2FA($userId) {
        return self::update($userId, [
            'two_factor_secret' => null,
            'two_factor_enabled' => false
        ]);
    }
    
    public static function verifyKYC($userId, $documentPath) {
        return self::update($userId, [
            'kyc_document_path' => $documentPath,
            'kyc_verified' => true
        ]);
    }
    
    public static function getStats($userId) {
        $db = Database::getInstance();
        
        $totalVolume = $db->fetch("
            SELECT COALESCE(SUM(t.total), 0) as volume
            FROM trades t
            WHERE t.buy_order_id IN (SELECT id FROM orders WHERE user_id = ?)
               OR t.sell_order_id IN (SELECT id FROM orders WHERE user_id = ?)
        ", [$userId, $userId]);
        
        $totalTrades = $db->fetch("
            SELECT COUNT(*) as count
            FROM trades t
            WHERE t.buy_order_id IN (SELECT id FROM orders WHERE user_id = ?)
               OR t.sell_order_id IN (SELECT id FROM orders WHERE user_id = ?)
        ", [$userId, $userId]);
        
        $totalOrders = $db->fetch("
            SELECT COUNT(*) as count
            FROM orders
            WHERE user_id = ?
        ", [$userId]);
        
        return [
            'total_trading_volume' => $totalVolume['volume'],
            'total_trades' => $totalTrades['count'],
            'total_orders' => $totalOrders['count']
        ];
    }
}
