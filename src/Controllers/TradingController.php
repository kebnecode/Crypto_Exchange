<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Models\Order;
use CryptoExchange\Models\TradingPair;
use CryptoExchange\Models\Wallet;

class TradingController {
    public function getPairs() {
        header('Content-Type: application/json');
        
        $pairs = TradingPair::getAll();
        
        echo json_encode([
            'success' => true,
            'data' => $pairs
        ]);
    }
    
    public function getPair($params) {
        header('Content-Type: application/json');
        
        $pair = TradingPair::findBySymbol($params['symbol']);
        
        if (!$pair) {
            http_response_code(404);
            echo json_encode(['error' => 'Trading pair not found']);
            return;
        }
        
        echo json_encode([
            'success' => true,
            'data' => $pair
        ]);
    }
    
    public function getTicker($params) {
        header('Content-Type: application/json');
        
        $pair = TradingPair::findBySymbol($params['symbol']);
        
        if (!$pair) {
            http_response_code(404);
            echo json_encode(['error' => 'Trading pair not found']);
            return;
        }
        
        $ticker = TradingPair::getTicker($pair['id']);
        
        echo json_encode([
            'success' => true,
            'data' => $ticker
        ]);
    }
    
    public function getOrderBook($params) {
        header('Content-Type: application/json');
        
        $pair = TradingPair::findBySymbol($params['symbol']);
        
        if (!$pair) {
            http_response_code(404);
            echo json_encode(['error' => 'Trading pair not found']);
            return;
        }
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $orderBook = TradingPair::getOrderBook($pair['id'], $limit);
        
        echo json_encode([
            'success' => true,
            'data' => $orderBook
        ]);
    }
    
    public function getRecentTrades($params) {
        header('Content-Type: application/json');
        
        $pair = TradingPair::findBySymbol($params['symbol']);
        
        if (!$pair) {
            http_response_code(404);
            echo json_encode(['error' => 'Trading pair not found']);
            return;
        }
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $trades = TradingPair::getRecentTrades($pair['id'], $limit);
        
        echo json_encode([
            'success' => true,
            'data' => $trades
        ]);
    }
    
    public function getMarketData($params) {
        header('Content-Type: application/json');
        
        $pair = TradingPair::findBySymbol($params['symbol']);
        
        if (!$pair) {
            http_response_code(404);
            echo json_encode(['error' => 'Trading pair not found']);
            return;
        }
        
        $timeframe = $_GET['timeframe'] ?? '1h';
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
        
        $marketData = TradingPair::getMarketData($pair['id'], $timeframe, $limit);
        
        echo json_encode([
            'success' => true,
            'data' => $marketData
        ]);
    }
    
    public function createOrder() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $required = ['symbol', 'type', 'side', 'quantity'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                http_response_code(400);
                echo json_encode(['error' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        if ($input['type'] === 'limit' && !isset($input['price'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Price is required for limit orders']);
            return;
        }
        
        if ($input['type'] === 'stop_limit' && !isset($input['stop_price'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Stop price is required for stop-limit orders']);
            return;
        }
        
        try {
            $pair = TradingPair::findBySymbol($input['symbol']);
            
            if (!$pair) {
                http_response_code(404);
                echo json_encode(['error' => 'Trading pair not found']);
                return;
            }
            
            $userId = Auth::user()['id'];
            
            if ($input['side'] === 'buy') {
                $totalCost = $input['quantity'] * ($input['price'] ?? 0);
                if ($input['type'] === 'market') {
                    $ticker = TradingPair::getTicker($pair['id']);
                    $totalCost = $input['quantity'] * $ticker['ask'];
                }
                
                $quoteCurrencyId = $pair['quote_currency_id'];
                Wallet::freezeBalance($userId, $quoteCurrencyId, $totalCost);
            } else {
                $baseCurrencyId = $pair['base_currency_id'];
                Wallet::freezeBalance($userId, $baseCurrencyId, $input['quantity']);
            }
            
            $orderData = [
                'user_id' => $userId,
                'trading_pair_id' => $pair['id'],
                'type' => $input['type'],
                'side' => $input['side'],
                'quantity' => $input['quantity'],
                'price' => $input['price'] ?? null,
                'stop_price' => $input['stop_price'] ?? null,
                'time_in_force' => $input['time_in_force'] ?? 'GTC'
            ];
            
            if ($input['type'] === 'iceberg') {
                $orderData['iceberg_display_quantity'] = $input['display_quantity'] ?? null;
            }
            
            if ($input['type'] === 'trailing_stop') {
                $orderData['trailing_stop_percentage'] = $input['trailing_percentage'] ?? null;
            }
            
            $orderId = Order::create($orderData);
            $order = Order::find($orderId);
            
            echo json_encode([
                'success' => true,
                'data' => $order
            ]);
            
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function cancelOrder($params) {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        try {
            $userId = Auth::user()['id'];
            $success = Order::cancel($params['id'], $userId);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Order cancelled successfully'
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Cannot cancel order']);
            }
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function getUserOrders() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $status = $_GET['status'] ?? null;
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        
        $orders = Order::getUserOrders($userId, $status, $limit, $offset);
        
        echo json_encode([
            'success' => true,
            'data' => $orders
        ]);
    }
    
    public function getUserOpenOrders() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $pairId = $_GET['pair_id'] ?? null;
        
        $orders = Order::getUserOpenOrders($userId, $pairId);
        
        echo json_encode([
            'success' => true,
            'data' => $orders
        ]);
    }
    
    public function getUserTrades() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
        $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
        
        $trades = \CryptoExchange\Models\User::getTradingHistory($userId, $limit, $offset);
        
        echo json_encode([
            'success' => true,
            'data' => $trades
        ]);
    }
}
