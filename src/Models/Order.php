<?php
namespace CryptoExchange\Models;

use CryptoExchange\Core\Database;

class Order {
    public static function create($data) {
        $db = Database::getInstance();
        
        $db->beginTransaction();
        
        try {
            $orderId = $db->insert('orders', $data);
            
            $order = self::find($orderId);
            
            if ($order['type'] === 'market') {
                self::executeMarketOrder($order);
            } else {
                self::processLimitOrder($order);
            }
            
            $db->commit();
            
            return $orderId;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }
    
    public static function find($id) {
        $db = Database::getInstance();
        return $db->fetch("
            SELECT o.*, tp.symbol as pair_symbol
            FROM orders o
            JOIN trading_pairs tp ON o.trading_pair_id = tp.id
            WHERE o.id = ?
        ", [$id]);
    }
    
    public static function getUserOrders($userId, $status = null, $limit = 50, $offset = 0) {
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
    
    public static function cancel($orderId, $userId) {
        $db = Database::getInstance();
        
        $order = self::find($orderId);
        
        if (!$order || $order['user_id'] !== $userId) {
            return false;
        }
        
        if ($order['status'] !== 'pending' && $order['status'] !== 'partial') {
            return false;
        }
        
        $db->beginTransaction();
        
        try {
            $db->update('orders', [
                'status' => 'cancelled'
            ], 'id = ?', [$orderId]);
            
            if ($order['side'] === 'buy') {
                Wallet::unfreezeBalance($userId, $order['trading_pair_id'], $order['remaining_quantity'] * $order['price']);
            } else {
                Wallet::unfreezeBalance($userId, $order['trading_pair_id'], $order['remaining_quantity'], true);
            }
            
            $db->commit();
            
            return true;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }
    
    private static function executeMarketOrder($order) {
        $db = Database::getInstance();
        
        $oppositeSide = $order['side'] === 'buy' ? 'sell' : 'buy';
        $priceCondition = $order['side'] === 'buy' ? 'price ASC' : 'price DESC';
        
        $matchingOrders = $db->fetchAll("
            SELECT * FROM orders
            WHERE trading_pair_id = ? AND side = ? AND status IN ('pending', 'partial')
            ORDER BY {$priceCondition}, created_at ASC
        ", [$order['trading_pair_id'], $oppositeSide]);
        
        $remainingQuantity = $order['quantity'];
        $totalCost = 0;
        
        foreach ($matchingOrders as $matchOrder) {
            if ($remainingQuantity <= 0) break;
            
            $tradeQuantity = min($remainingQuantity, $matchOrder['remaining_quantity']);
            $tradePrice = $matchOrder['price'];
            
            self::executeTrade($order, $matchOrder, $tradeQuantity, $tradePrice);
            
            $remainingQuantity -= $tradeQuantity;
            $totalCost += $tradeQuantity * $tradePrice;
        }
        
        if ($remainingQuantity > 0) {
            $db->update('orders', [
                'status' => 'partial',
                'filled_quantity' => $order['quantity'] - $remainingQuantity
            ], 'id = ?', [$order['id']]);
        } else {
            $db->update('orders', [
                'status' => 'filled',
                'filled_quantity' => $order['quantity']
            ], 'id = ?', [$order['id']]);
        }
    }
    
    private static function processLimitOrder($order) {
        $db = Database::getInstance();
        
        $oppositeSide = $order['side'] === 'buy' ? 'sell' : 'buy';
        $priceCondition = $order['side'] === 'buy' ? 'price <= ?' : 'price >= ?';
        $orderCondition = $order['side'] === 'buy' ? 'price ASC' : 'price DESC';
        
        $matchingOrders = $db->fetchAll("
            SELECT * FROM orders
            WHERE trading_pair_id = ? AND side = ? AND status IN ('pending', 'partial') AND {$priceCondition}
            ORDER BY {$orderCondition}, created_at ASC
        ", [$order['trading_pair_id'], $oppositeSide, $order['price']]);
        
        $remainingQuantity = $order['quantity'];
        
        foreach ($matchingOrders as $matchOrder) {
            if ($remainingQuantity <= 0) break;
            
            $tradeQuantity = min($remainingQuantity, $matchOrder['remaining_quantity']);
            $tradePrice = $order['price'];
            
            self::executeTrade($order, $matchOrder, $tradeQuantity, $tradePrice);
            
            $remainingQuantity -= $tradeQuantity;
        }
        
        if ($remainingQuantity > 0) {
            $db->update('orders', [
                'status' => 'pending',
                'filled_quantity' => $order['quantity'] - $remainingQuantity
            ], 'id = ?', [$order['id']]);
        } else {
            $db->update('orders', [
                'status' => 'filled',
                'filled_quantity' => $order['quantity']
            ], 'id = ?', [$order['id']]);
        }
    }
    
    private static function executeTrade($buyOrder, $sellOrder, $quantity, $price) {
        $db = Database::getInstance();
        
        $total = $quantity * $price;
        $makerFee = $total * 0.001;
        $takerFee = $total * 0.002;
        
        $db->insert('trades', [
            'buy_order_id' => $buyOrder['id'],
            'sell_order_id' => $sellOrder['id'],
            'trading_pair_id' => $buyOrder['trading_pair_id'],
            'price' => $price,
            'quantity' => $quantity,
            'buyer_fee' => $takerFee,
            'seller_fee' => $makerFee
        ]);
        
        self::updateOrderFill($buyOrder['id'], $quantity);
        self::updateOrderFill($sellOrder['id'], $quantity);
        
        $pair = TradingPair::find($buyOrder['trading_pair_id']);
        
        Wallet::addBalance($buyOrder['user_id'], $pair['base_currency_id'], $quantity - $takerFee);
        Wallet::addBalance($sellOrder['user_id'], $pair['quote_currency_id'], $total - $makerFee);
        
        if ($buyOrder['side'] === 'buy') {
            Wallet::unfreezeBalance($buyOrder['user_id'], $pair['quote_currency_id'], $total);
        } else {
            Wallet::unfreezeBalance($buyOrder['user_id'], $pair['base_currency_id'], $quantity);
        }
        
        if ($sellOrder['side'] === 'sell') {
            Wallet::unfreezeBalance($sellOrder['user_id'], $pair['base_currency_id'], $quantity);
        } else {
            Wallet::unfreezeBalance($sellOrder['user_id'], $pair['quote_currency_id'], $total);
        }
    }
    
    private static function updateOrderFill($orderId, $quantity) {
        $db = Database::getInstance();
        
        $order = $db->fetch("SELECT * FROM orders WHERE id = ?", [$orderId]);
        $newFilled = $order['filled_quantity'] + $quantity;
        
        if ($newFilled >= $order['quantity']) {
            $db->update('orders', [
                'filled_quantity' => $newFilled,
                'status' => 'filled'
            ], 'id = ?', [$orderId]);
        } else {
            $db->update('orders', [
                'filled_quantity' => $newFilled,
                'status' => 'partial'
            ], 'id = ?', [$orderId]);
        }
    }
    
    public static function getOpenOrders($pairId) {
        $db = Database::getInstance();
        
        return $db->fetchAll("
            SELECT * FROM orders
            WHERE trading_pair_id = ? AND status IN ('pending', 'partial')
            ORDER BY created_at ASC
        ", [$pairId]);
    }
    
    public static function getUserOpenOrders($userId, $pairId = null) {
        $db = Database::getInstance();
        
        $sql = "
            SELECT o.*, tp.symbol as pair_symbol
            FROM orders o
            JOIN trading_pairs tp ON o.trading_pair_id = tp.id
            WHERE o.user_id = ? AND o.status IN ('pending', 'partial')
        ";
        $params = [$userId];
        
        if ($pairId) {
            $sql .= " AND o.trading_pair_id = ?";
            $params[] = $pairId;
        }
        
        $sql .= " ORDER BY o.created_at DESC";
        
        return $db->fetchAll($sql, $params);
    }
}
