<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Models\User;
use CryptoExchange\Models\Order;
use CryptoExchange\Models\TradingPair;
use CryptoExchange\Models\Wallet;
use CryptoExchange\Models\Cryptocurrency;

class AdminController {
    public function getDashboard() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        // Get basic stats
        $stats = [
            'total_users' => $db->fetch("SELECT COUNT(*) as count FROM users")['count'],
            'active_users_24h' => $db->fetch("SELECT COUNT(*) as count FROM users WHERE last_login >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")['count'],
            'total_trades_24h' => $db->fetch("SELECT COUNT(*) as count FROM trades WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")['count'],
            'total_volume_24h' => $db->fetch("SELECT COALESCE(SUM(total), 0) as volume FROM trades WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")['volume'],
            'total_orders' => $db->fetch("SELECT COUNT(*) as count FROM orders")['count'],
            'open_orders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status IN ('pending', 'partial')")['count'],
            'total_deposits' => $db->fetch("SELECT COUNT(*) as count FROM deposits")['count'],
            'total_withdrawals' => $db->fetch("SELECT COUNT(*) as count FROM withdrawals")['count'],
            'pending_withdrawals' => $db->fetch("SELECT COUNT(*) as count FROM withdrawals WHERE status = 'pending'")['count']
        ];
        
        // Get recent activity
        $recentTrades = $db->fetchAll("
            SELECT t.*, tp.symbol, u.username
            FROM trades t
            JOIN trading_pairs tp ON t.trading_pair_id = tp.id
            JOIN orders o ON (t.buy_order_id = o.id OR t.sell_order_id = o.id)
            JOIN users u ON o.user_id = u.id
            ORDER BY t.created_at DESC
            LIMIT 10
        ");
        
        $recentUsers = $db->fetchAll("
            SELECT username, email, created_at, last_login
            FROM users
            ORDER BY created_at DESC
            LIMIT 10
        ");
        
        $recentDeposits = $db->fetchAll("
            SELECT d.*, c.symbol, u.username
            FROM deposits d
            JOIN cryptocurrencies c ON d.currency_id = c.id
            JOIN users u ON d.user_id = u.id
            ORDER BY d.created_at DESC
            LIMIT 10
        ");
        
        $recentWithdrawals = $db->fetchAll("
            SELECT w.*, c.symbol, u.username
            FROM withdrawals w
            JOIN cryptocurrencies c ON w.currency_id = c.id
            JOIN users u ON w.user_id = u.id
            ORDER BY w.created_at DESC
            LIMIT 10
        ");
        
        echo json_encode([
            'success' => true,
            'data' => [
                'stats' => $stats,
                'recent_trades' => $recentTrades,
                'recent_users' => $recentUsers,
                'recent_deposits' => $recentDeposits,
                'recent_withdrawals' => $recentWithdrawals
            ]
        ]);
    }
    
    public function getUsers() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $status = $_GET['status'] ?? null;
        $search = $_GET['search'] ?? null;
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $sql = "SELECT * FROM users WHERE 1=1";
        $params = [];
        
        if ($status) {
            $sql .= " AND status = ?";
            $params[] = $status;
        }
        
        if ($search) {
            $sql .= " AND (username LIKE ? OR email LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $users = $db->fetchAll($sql, $params);
        
        $total = $db->fetch("
            SELECT COUNT(*) as count FROM users WHERE 1=1
            " . ($status ? " AND status = ?" : "") . "
            " . ($search ? " AND (username LIKE ? OR email LIKE ?)" : "") . "
        ", array_filter($params, function($p) use ($limit, $offset) {
            return $p !== $limit && $p !== $offset;
        }));
        
        echo json_encode([
            'success' => true,
            'data' => [
                'users' => $users,
                'total' => $total['count'],
                'limit' => $limit,
                'offset' => $offset
            ]
        ]);
    }
    
    public function updateUserStatus($params) {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['status'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Status is required']);
            return;
        }
        
        $validStatuses = ['active', 'suspended', 'banned'];
        if (!in_array($input['status'], $validStatuses)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid status']);
            return;
        }
        
        try {
            $success = User::update($params['id'], ['status' => $input['status']]);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'User status updated successfully'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Failed to update user status']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getOrders() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $status = $_GET['status'] ?? null;
        $userId = $_GET['user_id'] ?? null;
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $sql = "
            SELECT o.*, tp.symbol as pair_symbol, u.username
            FROM orders o
            JOIN trading_pairs tp ON o.trading_pair_id = tp.id
            JOIN users u ON o.user_id = u.id
            WHERE 1=1
        ";
        $params = [];
        
        if ($status) {
            $sql .= " AND o.status = ?";
            $params[] = $status;
        }
        
        if ($userId) {
            $sql .= " AND o.user_id = ?";
            $params[] = $userId;
        }
        
        $sql .= " ORDER BY o.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $orders = $db->fetchAll($sql, $params);
        
        echo json_encode([
            'success' => true,
            'data' => $orders
        ]);
    }
    
    public function getWithdrawals() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $status = $_GET['status'] ?? 'pending';
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $withdrawals = $db->fetchAll("
            SELECT w.*, c.symbol, u.username, u.email
            FROM withdrawals w
            JOIN cryptocurrencies c ON w.currency_id = c.id
            JOIN users u ON w.user_id = u.id
            WHERE w.status = ?
            ORDER BY w.created_at ASC
        ", [$status]);
        
        echo json_encode([
            'success' => true,
            'data' => $withdrawals
        ]);
    }
    
    public function approveWithdrawal($params) {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        try {
            $withdrawalId = $params['id'];
            $txHash = $input['tx_hash'] ?? null;
            
            $success = Wallet::confirmWithdrawal($withdrawalId, $txHash);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Withdrawal approved successfully'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Failed to approve withdrawal']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function rejectWithdrawal($params) {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['reason'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Rejection reason is required']);
            return;
        }
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            $withdrawal = $db->fetch("SELECT * FROM withdrawals WHERE id = ?", [$params['id']]);
            
            if (!$withdrawal) {
                http_response_code(404);
                echo json_encode(['error' => 'Withdrawal not found']);
                return;
            }
            
            // Refund the amount back to user
            Wallet::addBalance($withdrawal['user_id'], $withdrawal['currency_id'], $withdrawal['amount'] + $withdrawal['fee']);
            
            // Update withdrawal status
            $db->update('withdrawals', [
                'status' => 'failed',
                'admin_notes' => $input['reason']
            ], 'id = ?', [$params['id']]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Withdrawal rejected and refunded'
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getTradingPairs() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $pairs = TradingPair::getAll(false); // Include inactive pairs
        
        echo json_encode([
            'success' => true,
            'data' => $pairs
        ]);
    }
    
    public function updateTradingPair($params) {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $allowedFields = ['is_active', 'min_order_size', 'max_order_size', 'price_precision', 'quantity_precision', 'sort_order'];
        $updateData = [];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updateData[$field] = $input[$field];
            }
        }
        
        if (empty($updateData)) {
            http_response_code(400);
            echo json_encode(['error' => 'No valid fields to update']);
            return;
        }
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            $success = $db->update('trading_pairs', $updateData, 'id = ?', [$params['id']]);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Trading pair updated successfully'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Failed to update trading pair']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getCryptocurrencies() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $cryptos = Cryptocurrency::getAll(false); // Include inactive cryptos
        
        echo json_encode([
            'success' => true,
            'data' => $cryptos
        ]);
    }
    
    public function updateCryptocurrency($params) {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $allowedFields = ['is_active', 'min_withdrawal', 'withdrawal_fee', 'decimal_places'];
        $updateData = [];
        
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updateData[$field] = $input[$field];
            }
        }
        
        if (empty($updateData)) {
            http_response_code(400);
            echo json_encode(['error' => 'No valid fields to update']);
            return;
        }
        
        try {
            $success = Cryptocurrency::update($params['id'], $updateData);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Cryptocurrency updated successfully'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Failed to update cryptocurrency']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getSystemLogs() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        $action = $_GET['action'] ?? null;
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $sql = "SELECT al.*, u.username FROM audit_log al LEFT JOIN users u ON al.user_id = u.id WHERE 1=1";
        $params = [];
        
        if ($action) {
            $sql .= " AND al.action LIKE ?";
            $params[] = "%$action%";
        }
        
        $sql .= " ORDER BY al.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $logs = $db->fetchAll($sql, $params);
        
        echo json_encode([
            'success' => true,
            'data' => $logs
        ]);
    }
    
    public function getAnalytics() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        $db = \CryptoExchange\Core\Database::getInstance();
        
        // Daily volume for last 30 days
        $dailyVolume = $db->fetchAll("
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as trade_count,
                COALESCE(SUM(total), 0) as volume
            FROM trades
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        
        // Top trading pairs by volume
        $topPairs = $db->fetchAll("
            SELECT 
                tp.symbol,
                COUNT(t.id) as trade_count,
                COALESCE(SUM(t.total), 0) as volume
            FROM trading_pairs tp
            LEFT JOIN trades t ON tp.id = t.trading_pair_id
            WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            GROUP BY tp.id, tp.symbol
            HAVING trade_count > 0
            ORDER BY volume DESC
            LIMIT 10
        ");
        
        // User registration trends
        $userTrends = $db->fetchAll("
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as new_users
            FROM users
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        
        echo json_encode([
            'success' => true,
            'data' => [
                'daily_volume' => $dailyVolume,
                'top_pairs' => $topPairs,
                'user_trends' => $userTrends
            ]
        ]);
    }
}
