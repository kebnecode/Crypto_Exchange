<?php
namespace CryptoExchange\Services;

use CryptoExchange\Core\Config;
use CryptoExchange\Core\Database;

class CoinGeckoService {
    private $baseURL;
    private $apiKey;
    private $timeout;
    
    public function __construct() {
        $config = Config::get('api.coingecko');
        $this->baseURL = $config['base_url'];
        $this->apiKey = $config['api_key'] ?? null;
        $this->timeout = $config['timeout'];
    }
    
    public function getPrice($coinId, $vsCurrency = 'usd') {
        $url = "{$this->baseURL}/simple/price";
        $params = [
            'ids' => $coinId,
            'vs_currencies' => $vsCurrency,
            'include_24hr_change' => 'true',
            'include_24hr_vol' => 'true'
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        $response = $this->makeRequest($url, $params);
        
        if (isset($response[$coinId])) {
            return [
                'price' => $response[$coinId][$vsCurrency],
                'change_24h' => $response[$coinId][$vsCurrency . '_24h_change'] ?? 0,
                'volume_24h' => $response[$coinId][$vsCurrency . '_24h_vol'] ?? 0
            ];
        }
        
        return null;
    }
    
    public function getPrices(array $coinIds, $vsCurrency = 'usd') {
        $url = "{$this->baseURL}/simple/price";
        $params = [
            'ids' => implode(',', $coinIds),
            'vs_currencies' => $vsCurrency,
            'include_24hr_change' => 'true',
            'include_24hr_vol' => 'true',
            'include_market_cap' => 'true'
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function getMarketData($coinId, $vsCurrency = 'usd', $days = 7) {
        $url = "{$this->baseURL}/coins/{$coinId}/market_chart";
        $params = [
            'vs_currency' => $vsCurrency,
            'days' => $days,
            'interval' => $this->getInterval($days)
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        $response = $this->makeRequest($url, $params);
        
        if (isset($response['prices'])) {
            return $this->formatMarketData($response);
        }
        
        return null;
    }
    
    public function getTopCoins($vsCurrency = 'usd', $perPage = 100, $page = 1) {
        $url = "{$this->baseURL}/coins/markets";
        $params = [
            'vs_currency' => $vsCurrency,
            'order' => 'market_cap_desc',
            'per_page' => $perPage,
            'page' => $page,
            'sparkline' => 'false',
            'price_change_percentage' => '24h'
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function getTrendingCoins() {
        $url = "{$this->baseURL}/search/trending";
        $params = [];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function getGlobalMarketData() {
        $url = "{$this->baseURL}/global";
        $params = [];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function searchCoins($query) {
        $url = "{$this->baseURL}/search";
        $params = [
            'query' => $query
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function getCoinDetails($coinId) {
        $url = "{$this->baseURL}/coins/{$coinId}";
        $params = [
            'localization' => 'false',
            'tickers' => 'false',
            'market_data' => 'true',
            'community_data' => 'false',
            'developer_data' => 'false',
            'sparkline' => 'false'
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function getHistoricalData($coinId, $date, $vsCurrency = 'usd') {
        $url = "{$this->baseURL}/coins/{$coinId}/history";
        $params = [
            'date' => $date,
            'localization' => 'false'
        ];
        
        if ($this->apiKey) {
            $params['x_cg_demo_api_key'] = $this->apiKey;
        }
        
        return $this->makeRequest($url, $params);
    }
    
    public function updateExchangePrices() {
        $db = Database::getInstance();
        
        // Get all active cryptocurrencies from our database
        $cryptos = $db->fetchAll("SELECT * FROM cryptocurrencies WHERE is_active = 1");
        
        // Map our symbols to CoinGecko IDs
        $coinMap = $this->getCoinMapping();
        $coinIds = [];
        
        foreach ($cryptos as $crypto) {
            if (isset($coinMap[$crypto['symbol']])) {
                $coinIds[] = $coinMap[$crypto['symbol']];
            }
        }
        
        if (empty($coinIds)) {
            return false;
        }
        
        // Get prices from CoinGecko
        $prices = $this->getPrices($coinIds);
        
        // Update our database with new prices
        foreach ($cryptos as $crypto) {
            $coingeckoId = $coinMap[$crypto['symbol']] ?? null;
            
            if ($coingeckoId && isset($prices[$coingeckoId])) {
                $priceData = $prices[$coingeckoId];
                
                // Update market_data table
                $this->updateMarketDataTable($crypto['id'], $priceData);
                
                // Log price update
                $this->logPriceUpdate($crypto['id'], $priceData['usd']);
            }
        }
        
        return true;
    }
    
    private function makeRequest($url, $params = []) {
        $queryString = http_build_query($params);
        $fullUrl = $url . '?' . $queryString;
        
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $fullUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'CryptoExchange/1.0'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new \Exception("Curl error: $error");
        }
        
        if ($httpCode !== 200) {
            throw new \Exception("HTTP error: $httpCode");
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception("JSON decode error: " . json_last_error_msg());
        }
        
        return $data;
    }
    
    private function getInterval($days) {
        if ($days <= 1) return 'hourly';
        if ($days <= 7) return 'daily';
        if ($days <= 30) return 'daily';
        if ($days <= 90) return 'daily';
        return 'weekly';
    }
    
    private function formatMarketData($data) {
        $formatted = [];
        
        if (isset($data['prices'])) {
            foreach ($data['prices'] as $price) {
                $formatted[] = [
                    'timestamp' => $price[0],
                    'price' => $price[1],
                    'volume' => 0,
                    'high' => $price[1],
                    'low' => $price[1],
                    'open' => $price[1],
                    'close' => $price[1]
                ];
            }
        }
        
        return $formatted;
    }
    
    private function getCoinMapping() {
        return [
            'BTC' => 'bitcoin',
            'ETH' => 'ethereum',
            'USDT' => 'tether',
            'BNB' => 'binancecoin',
            'ADA' => 'cardano',
            'DOT' => 'polkadot',
            'SOL' => 'solana',
            'XRP' => 'ripple',
            'DOGE' => 'dogecoin',
            'LTC' => 'litecoin',
            'BCH' => 'bitcoin-cash',
            'LINK' => 'chainlink',
            'MATIC' => 'matic-network',
            'AVAX' => 'avalanche-2',
            'ATOM' => 'cosmos',
            'UNI' => 'uniswap',
            'AAVE' => 'aave',
            'COMP' => 'compound-governance-token',
            'MKR' => 'maker',
            'SUSHI' => 'sushi',
            'CRV' => 'curve-dao-token',
            'YFI' => 'yearn-finance',
            'SNX' => 'synthetix-network-token',
            'REN' => 'republic-protocol',
            'KNC' => 'kyber-network-crystal',
            'ZRX' => '0x',
            'BAND' => 'band-protocol',
            'BAL' => 'balancer',
            'LRC' => 'loopring',
            'MANA' => 'decentraland',
            'ENJ' => 'enjincoin',
            'SAND' => 'the-sandbox',
            'CHZ' => 'chiliz',
            'AXS' => 'axie-infinity',
            'GALA' => 'gala',
            'FTM' => 'fantom',
            'NEAR' => 'near',
            'APT' => 'aptos',
            'ARB' => 'arbitrum',
            'OP' => 'optimism',
            'MANTA' => 'manta-network',
            'SEI' => 'sei-network',
            'TIA' => 'celestia',
            'INJ' => 'injective-protocol',
            'PYTH' => 'pyth-network',
            'JUP' => 'jupiter',
            'BONK' => 'bonk',
            'WIF' => 'dogwifhat',
            'PEPE' => 'pepe'
        ];
    }
    
    private function updateMarketDataTable($cryptoId, $priceData) {
        $db = Database::getInstance();
        
        // Update hourly market data
        $timestamp = date('Y-m-d H:00:00');
        
        $existing = $db->fetch("
            SELECT id FROM market_data 
            WHERE timestamp = ? AND timeframe = '1h'
        ", [$timestamp]);
        
        $marketData = [
            'open_price' => $priceData['usd'],
            'high_price' => $priceData['usd'],
            'low_price' => $priceData['usd'],
            'close_price' => $priceData['usd'],
            'volume' => $priceData['usd_24h_vol'] ?? 0,
            'timestamp' => $timestamp
        ];
        
        if ($existing) {
            $db->update('market_data', $marketData, 'id = ?', [$existing['id']]);
        } else {
            $marketData['trading_pair_id'] = $this->getTradingPairId($cryptoId);
            $marketData['timeframe'] = '1h';
            $db->insert('market_data', $marketData);
        }
    }
    
    private function getTradingPairId($cryptoId) {
        $db = Database::getInstance();
        
        // Find a trading pair that includes this cryptocurrency
        $pair = $db->fetch("
            SELECT id FROM trading_pairs 
            WHERE base_currency_id = ? OR quote_currency_id = ?
            LIMIT 1
        ", [$cryptoId, $cryptoId]);
        
        return $pair['id'] ?? null;
    }
    
    private function logPriceUpdate($cryptoId, $price) {
        $db = Database::getInstance();
        
        $db->insert('price_updates', [
            'currency_id' => $cryptoId,
            'price' => $price,
            'source' => 'coingecko',
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function getCachedPrice($coinId, $vsCurrency = 'usd', $cacheTime = 60) {
        $cacheKey = "price_{$coinId}_{$vsCurrency}";
        $cacheFile = sys_get_temp_dir() . "/crypto_exchange_cache_{$cacheKey}.json";
        
        if (file_exists($cacheFile)) {
            $cacheData = json_decode(file_get_contents($cacheFile), true);
            
            if (time() - $cacheData['timestamp'] < $cacheTime) {
                return $cacheData['data'];
            }
        }
        
        $priceData = $this->getPrice($coinId, $vsCurrency);
        
        if ($priceData) {
            file_put_contents($cacheFile, json_encode([
                'timestamp' => time(),
                'data' => $priceData
            ]));
        }
        
        return $priceData;
    }
    
    public function clearCache() {
        $cacheFiles = glob(sys_get_temp_dir() . '/crypto_exchange_cache_*.json');
        
        foreach ($cacheFiles as $file) {
            unlink($file);
        }
        
        return true;
    }
}
