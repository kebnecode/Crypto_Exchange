<?php
namespace CryptoExchange\Models;

use CryptoExchange\Core\Database;

class Cryptocurrency {
    public static function getAll($activeOnly = true) {
        $db = Database::getInstance();
        
        $sql = "SELECT * FROM cryptocurrencies";
        $params = [];
        
        if ($activeOnly) {
            $sql .= " WHERE is_active = 1";
        }
        
        $sql .= " ORDER BY sort_order ASC, symbol ASC";
        
        return $db->fetchAll($sql, $params);
    }
    
    public static function find($id) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM cryptocurrencies WHERE id = ?", [$id]);
    }
    
    public static function findBySymbol($symbol) {
        $db = Database::getInstance();
        return $db->fetch("SELECT * FROM cryptocurrencies WHERE symbol = ?", [$symbol]);
    }
    
    public static function create($data) {
        $db = Database::getInstance();
        return $db->insert('cryptocurrencies', $data);
    }
    
    public static function update($id, $data) {
        $db = Database::getInstance();
        return $db->update('cryptocurrencies', $data, 'id = ?', [$id]);
    }
    
    public static function getMarketData($symbol) {
        $db = Database::getInstance();
        
        $currency = self::findBySymbol($symbol);
        if (!$currency) {
            return null;
        }
        
        // Get 24h stats
        $stats24h = $db->fetch("
            SELECT 
                COUNT(*) as trade_count,
                COALESCE(SUM(t.total), 0) as volume_24h,
                COALESCE(MIN(t.price), 0) as low_24h,
                COALESCE(MAX(t.price), 0) as high_24h
            FROM trades t
            JOIN trading_pairs tp ON t.trading_pair_id = tp.id
            WHERE (tp.base_currency_id = ? OR tp.quote_currency_id = ?)
            AND t.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ", [$currency['id'], $currency['id']]);
        
        // Get last price
        $lastTrade = $db->fetch("
            SELECT t.price, t.created_at
            FROM trades t
            JOIN trading_pairs tp ON t.trading_pair_id = tp.id
            WHERE (tp.base_currency_id = ? OR tp.quote_currency_id = ?)
            ORDER BY t.created_at DESC
            LIMIT 1
        ", [$currency['id'], $currency['id']]);
        
        return [
            'currency' => $currency,
            'stats' => $stats24h,
            'last_price' => $lastTrade['price'] ?? 0,
            'last_trade_time' => $lastTrade['created_at'] ?? null
        ];
    }
    
    public static function getPrices() {
        $db = Database::getInstance();
        
        $currencies = self::getAll();
        $prices = [];
        
        foreach ($currencies as $currency) {
            $lastTrade = $db->fetch("
                SELECT t.price
                FROM trades t
                JOIN trading_pairs tp ON t.trading_pair_id = tp.id
                WHERE tp.base_currency_id = ? OR tp.quote_currency_id = ?
                ORDER BY t.created_at DESC
                LIMIT 1
            ", [$currency['id'], $currency['id']]);
            
            $prices[$currency['symbol']] = [
                'price' => $lastTrade['price'] ?? 0,
                'currency' => $currency
            ];
        }
        
        return $prices;
    }
    
    public static function updatePriceFromAPI($symbol) {
        $config = \CryptoExchange\Core\Config::get('api.coingecko');
        
        $url = "{$config['base_url']}/simple/price?ids={$symbol}&vs_currencies=usd";
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $config['timeout']);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new \Exception("Failed to fetch price from API");
        }
        
        $data = json_decode($response, true);
        
        if (!isset($data[$symbol]['usd'])) {
            throw new \Exception("Invalid price data received");
        }
        
        return $data[$symbol]['usd'];
    }
    
    public static function getTopMovers($limit = 10) {
        $db = Database::getInstance();
        
        $movers = $db->fetchAll("
            SELECT 
                c.symbol,
                c.name,
                t1.price as current_price,
                t2.price as price_24h_ago,
                ((t1.price - t2.price) / t2.price * 100) as change_percentage
            FROM cryptocurrencies c
            JOIN (
                SELECT 
                    tp.base_currency_id as currency_id,
                    t.price,
                    ROW_NUMBER() OVER (PARTITION BY tp.base_currency_id ORDER BY t.created_at DESC) as rn
                FROM trades t
                JOIN trading_pairs tp ON t.trading_pair_id = tp.id
            ) t1 ON c.id = t1.currency_id AND t1.rn = 1
            JOIN (
                SELECT 
                    tp.base_currency_id as currency_id,
                    t.price,
                    ROW_NUMBER() OVER (PARTITION BY tp.base_currency_id ORDER BY t.created_at ASC) as rn
                FROM trades t
                JOIN trading_pairs tp ON t.trading_pair_id = tp.id
                WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ) t2 ON c.id = t2.currency_id AND t2.rn = 1
            WHERE c.is_active = 1
            ORDER BY ABS(change_percentage) DESC
            LIMIT ?
        ", [$limit]);
        
        return $movers;
    }
    
    public static function getVolumeRanking($limit = 20) {
        $db = Database::getInstance();
        
        return $db->fetchAll("
            SELECT 
                c.symbol,
                c.name,
                COALESCE(SUM(t.total), 0) as volume_24h,
                COUNT(t.id) as trade_count_24h
            FROM cryptocurrencies c
            LEFT JOIN trading_pairs tp1 ON c.id = tp1.base_currency_id
            LEFT JOIN trading_pairs tp2 ON c.id = tp2.quote_currency_id
            LEFT JOIN trades t ON (t.trading_pair_id = tp1.id OR t.trading_pair_id = tp2.id)
                AND t.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            WHERE c.is_active = 1
            GROUP BY c.id, c.symbol, c.name
            HAVING volume_24h > 0
            ORDER BY volume_24h DESC
            LIMIT ?
        ", [$limit]);
    }
}
