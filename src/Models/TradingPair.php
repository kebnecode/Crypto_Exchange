<?php
namespace CryptoExchange\Models;

use CryptoExchange\Core\Database;

class TradingPair {
    public static function getAll($activeOnly = true) {
        $db = Database::getInstance();
        $sql = "
            SELECT tp.*, 
                   c1.symbol as base_symbol, c1.name as base_name,
                   c2.symbol as quote_symbol, c2.name as quote_name
            FROM trading_pairs tp
            JOIN cryptocurrencies c1 ON tp.base_currency_id = c1.id
            JOIN cryptocurrencies c2 ON tp.quote_currency_id = c2.id
        ";
        
        if ($activeOnly) {
            $sql .= " WHERE tp.is_active = 1";
        }
        
        $sql .= " ORDER BY tp.sort_order ASC, tp.symbol ASC";
        
        return $db->fetchAll($sql);
    }
    
    public static function find($id) {
        $db = Database::getInstance();
        return $db->fetch("
            SELECT tp.*, 
                   c1.symbol as base_symbol, c1.name as base_name,
                   c2.symbol as quote_symbol, c2.name as quote_name
            FROM trading_pairs tp
            JOIN cryptocurrencies c1 ON tp.base_currency_id = c1.id
            JOIN cryptocurrencies c2 ON tp.quote_currency_id = c2.id
            WHERE tp.id = ?
        ", [$id]);
    }
    
    public static function findBySymbol($symbol) {
        $db = Database::getInstance();
        return $db->fetch("
            SELECT tp.*, 
                   c1.symbol as base_symbol, c1.name as base_name,
                   c2.symbol as quote_symbol, c2.name as quote_name
            FROM trading_pairs tp
            JOIN cryptocurrencies c1 ON tp.base_currency_id = c1.id
            JOIN cryptocurrencies c2 ON tp.quote_currency_id = c2.id
            WHERE tp.symbol = ?
        ", [$symbol]);
    }
    
    public static function getTicker($pairId) {
        $db = Database::getInstance();
        
        $lastTrade = $db->fetch("
            SELECT price, quantity, created_at
            FROM trades
            WHERE trading_pair_id = ?
            ORDER BY created_at DESC
            LIMIT 1
        ", [$pairId]);
        
        $volume24h = $db->fetch("
            SELECT COALESCE(SUM(quantity), 0) as volume,
                   COALESCE(SUM(total), 0) as total_volume,
                   MIN(price) as low_24h,
                   MAX(price) as high_24h
            FROM trades
            WHERE trading_pair_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ", [$pairId]);
        
        $open24h = $db->fetch("
            SELECT price
            FROM trades
            WHERE trading_pair_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ORDER BY created_at ASC
            LIMIT 1
        ", [$pairId]);
        
        $orders = self::getOrderBookSummary($pairId);
        
        return [
            'symbol' => self::find($pairId)['symbol'],
            'last_price' => $lastTrade['price'] ?? 0,
            'last_quantity' => $lastTrade['quantity'] ?? 0,
            'last_trade_time' => $lastTrade['created_at'] ?? null,
            'volume_24h' => $volume24h['volume'] ?? 0,
            'total_volume_24h' => $volume24h['total_volume'] ?? 0,
            'high_24h' => $volume24h['high_24h'] ?? 0,
            'low_24h' => $volume24h['low_24h'] ?? 0,
            'open_24h' => $open24h['price'] ?? 0,
            'change_24h' => $open24h['price'] ? (($lastTrade['price'] ?? 0) - $open24h['price']) / $open24h['price'] * 100 : 0,
            'bid' => $orders['best_bid'],
            'ask' => $orders['best_ask'],
            'spread' => $orders['spread']
        ];
    }
    
    public static function getOrderBook($pairId, $limit = 20) {
        $db = Database::getInstance();
        
        $buyOrders = $db->fetchAll("
            SELECT price, SUM(remaining_quantity) as quantity
            FROM orders
            WHERE trading_pair_id = ? AND side = 'buy' AND status IN ('pending', 'partial')
            GROUP BY price
            ORDER BY price DESC
            LIMIT ?
        ", [$pairId, $limit]);
        
        $sellOrders = $db->fetchAll("
            SELECT price, SUM(remaining_quantity) as quantity
            FROM orders
            WHERE trading_pair_id = ? AND side = 'sell' AND status IN ('pending', 'partial')
            GROUP BY price
            ORDER BY price ASC
            LIMIT ?
        ", [$pairId, $limit]);
        
        return [
            'bids' => $buyOrders,
            'asks' => $sellOrders
        ];
    }
    
    public static function getOrderBookSummary($pairId) {
        $db = Database::getInstance();
        
        $bestBid = $db->fetch("
            SELECT price
            FROM orders
            WHERE trading_pair_id = ? AND side = 'buy' AND status IN ('pending', 'partial')
            ORDER BY price DESC
            LIMIT 1
        ", [$pairId]);
        
        $bestAsk = $db->fetch("
            SELECT price
            FROM orders
            WHERE trading_pair_id = ? AND side = 'sell' AND status IN ('pending', 'partial')
            ORDER BY price ASC
            LIMIT 1
        ", [$pairId]);
        
        $bid = $bestBid['price'] ?? 0;
        $ask = $bestAsk['price'] ?? 0;
        $spread = $bid && $ask ? $ask - $bid : 0;
        
        return [
            'best_bid' => $bid,
            'best_ask' => $ask,
            'spread' => $spread
        ];
    }
    
    public static function getRecentTrades($pairId, $limit = 50) {
        $db = Database::getInstance();
        
        return $db->fetchAll("
            SELECT t.price, t.quantity, t.total, t.created_at,
                   CASE WHEN o1.user_id = o2.user_id THEN 'self' ELSE 'other' END as trade_type
            FROM trades t
            JOIN orders o1 ON t.buy_order_id = o1.id
            JOIN orders o2 ON t.sell_order_id = o2.id
            WHERE t.trading_pair_id = ?
            ORDER BY t.created_at DESC
            LIMIT ?
        ", [$pairId, $limit]);
    }
    
    public static function getMarketData($pairId, $timeframe = '1h', $limit = 100) {
        $db = Database::getInstance();
        
        $intervalMap = [
            '1m' => 'INTERVAL 1 MINUTE',
            '5m' => 'INTERVAL 5 MINUTE',
            '15m' => 'INTERVAL 15 MINUTE',
            '30m' => 'INTERVAL 30 MINUTE',
            '1h' => 'INTERVAL 1 HOUR',
            '4h' => 'INTERVAL 4 HOUR',
            '1d' => 'INTERVAL 1 DAY',
            '1w' => 'INTERVAL 1 WEEK'
        ];
        
        $interval = $intervalMap[$timeframe] ?? 'INTERVAL 1 HOUR';
        
        return $db->fetchAll("
            SELECT 
                timestamp,
                open_price,
                high_price,
                low_price,
                close_price,
                volume
            FROM market_data
            WHERE trading_pair_id = ? AND timeframe = ?
            ORDER BY timestamp DESC
            LIMIT ?
        ", [$pairId, $timeframe, $limit]);
    }
    
    public static function updateMarketData($pairId, $timeframe, $data) {
        $db = Database::getInstance();
        
        $existing = $db->fetch("
            SELECT id FROM market_data
            WHERE trading_pair_id = ? AND timeframe = ? AND timestamp = ?
        ", [$pairId, $timeframe, $data['timestamp']]);
        
        if ($existing) {
            return $db->update('market_data', $data, 'id = ?', [$existing['id']]);
        } else {
            return $db->insert('market_data', array_merge($data, [
                'trading_pair_id' => $pairId,
                'timeframe' => $timeframe
            ]));
        }
    }
}
