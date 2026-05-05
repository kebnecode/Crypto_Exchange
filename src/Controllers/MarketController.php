<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Services\CoinGeckoService;
use CryptoExchange\Models\Cryptocurrency;

class MarketController {
    private $coinGeckoService;
    
    public function __construct() {
        $this->coinGeckoService = new CoinGeckoService();
    }
    
    public function getGlobalMarketData() {
        header('Content-Type: application/json');
        
        try {
            $globalData = $this->coinGeckoService->getGlobalMarketData();
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'total_market_cap' => $globalData['data']['total_market_cap']['usd'] ?? 0,
                    'total_volume_24h' => $globalData['data']['total_volume']['usd'] ?? 0,
                    'bitcoin_dominance' => $globalData['data']['market_cap_percentage']['btc'] ?? 0,
                    'ethereum_dominance' => $globalData['data']['market_cap_percentage']['eth'] ?? 0,
                    'active_cryptocurrencies' => $globalData['data']['active_cryptocurrencies'] ?? 0,
                    'market_cap_change_24h' => $globalData['data']['market_cap_change_percentage_24h_usd'] ?? 0
                ]
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch global market data: ' . $e->getMessage()]);
        }
    }
    
    public function getTopCoins() {
        header('Content-Type: application/json');
        
        $perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 50;
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $vsCurrency = $_GET['vs_currency'] ?? 'usd';
        
        try {
            $topCoins = $this->coinGeckoService->getTopCoins($vsCurrency, $perPage, $page);
            
            $formattedCoins = array_map(function($coin) {
                return [
                    'id' => $coin['id'],
                    'symbol' => $coin['symbol'],
                    'name' => $coin['name'],
                    'current_price' => $coin['current_price'],
                    'market_cap' => $coin['market_cap'],
                    'market_cap_rank' => $coin['market_cap_rank'],
                    'total_volume' => $coin['total_volume'],
                    'price_change_24h' => $coin['price_change_24h'],
                    'price_change_percentage_24h' => $coin['price_change_percentage_24h'],
                    'circulating_supply' => $coin['circulating_supply'],
                    'total_supply' => $coin['total_supply'],
                    'max_supply' => $coin['max_supply'],
                    'ath' => $coin['ath'],
                    'ath_change_percentage' => $coin['ath_change_percentage'],
                    'atl' => $coin['atl'],
                    'atl_change_percentage' => $coin['atl_change_percentage'],
                    'last_updated' => $coin['last_updated']
                ];
            }, $topCoins);
            
            echo json_encode([
                'success' => true,
                'data' => $formattedCoins
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch top coins: ' . $e->getMessage()]);
        }
    }
    
    public function getTrendingCoins() {
        header('Content-Type: application/json');
        
        try {
            $trending = $this->coinGeckoService->getTrendingCoins();
            
            $formattedTrending = array_map(function($item) {
                $coin = $item['item'];
                return [
                    'id' => $coin['id'],
                    'name' => $coin['name'],
                    'symbol' => $coin['symbol'],
                    'market_cap_rank' => $coin['market_cap_rank'],
                    'price_btc' => $coin['price_btc'],
                    'score' => $coin['score'],
                    'large_price_change_percentage' => $coin['large_price_change_percentage'] ?? null,
                    'price_change_percentage' => $coin['data']['price_change_percentage_24h']['usd'] ?? 0,
                    'market_cap' => $coin['data']['market_cap'] ?? 0,
                    'total_volume' => $coin['data']['total_volume']['usd'] ?? 0,
                    'sparkline' => $coin['data']['sparkline'] ?? []
                ];
            }, $trending['coins'] ?? []);
            
            echo json_encode([
                'success' => true,
                'data' => $formattedTrending
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch trending coins: ' . $e->getMessage()]);
        }
    }
    
    public function getCoinDetails($params) {
        header('Content-Type: application/json');
        
        $coinId = $params['id'];
        
        try {
            $details = $this->coinGeckoService->getCoinDetails($coinId);
            
            $formattedDetails = [
                'id' => $details['id'],
                'symbol' => $details['symbol'],
                'name' => $details['name'],
                'description' => $details['description']['en'] ?? '',
                'categories' => $details['categories'] ?? [],
                'market_data' => [
                    'current_price' => $details['market_data']['current_price']['usd'] ?? 0,
                    'market_cap' => $details['market_data']['market_cap']['usd'] ?? 0,
                    'market_cap_rank' => $details['market_data']['market_cap_rank'],
                    'total_volume' => $details['market_data']['total_volume']['usd'] ?? 0,
                    'high_24h' => $details['market_data']['high_24h']['usd'] ?? 0,
                    'low_24h' => $details['market_data']['low_24h']['usd'] ?? 0,
                    'price_change_24h' => $details['market_data']['price_change_24h_in_currency']['usd'] ?? 0,
                    'price_change_percentage_24h' => $details['market_data']['price_change_percentage_24h'] ?? 0,
                    'price_change_7d' => $details['market_data']['price_change_7d_in_currency']['usd'] ?? 0,
                    'price_change_percentage_7d' => $details['market_data']['price_change_percentage_7d'] ?? 0,
                    'price_change_30d' => $details['market_data']['price_change_30d_in_currency']['usd'] ?? 0,
                    'price_change_percentage_30d' => $details['market_data']['price_change_percentage_30d'] ?? 0,
                    'circulating_supply' => $details['market_data']['circulating_supply'],
                    'total_supply' => $details['market_data']['total_supply'],
                    'max_supply' => $details['market_data']['max_supply'],
                    'ath' => $details['market_data']['ath']['usd'] ?? 0,
                    'ath_change_percentage' => $details['market_data']['ath_change_percentage']['usd'] ?? 0,
                    'ath_date' => $details['market_data']['ath_date']['usd'] ?? null,
                    'atl' => $details['market_data']['atl']['usd'] ?? 0,
                    'atl_change_percentage' => $details['market_data']['atl_change_percentage']['usd'] ?? 0,
                    'atl_date' => $details['market_data']['atl_date']['usd'] ?? null,
                    'last_updated' => $details['market_data']['last_updated']
                ]
            ];
            
            echo json_encode([
                'success' => true,
                'data' => $formattedDetails
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch coin details: ' . $e->getMessage()]);
        }
    }
    
    public function getHistoricalData($params) {
        header('Content-Type: application/json');
        
        $coinId = $params['id'];
        $days = isset($_GET['days']) ? (int)$_GET['days'] : 7;
        $vsCurrency = $_GET['vs_currency'] ?? 'usd';
        
        try {
            $historicalData = $this->coinGeckoService->getMarketData($coinId, $vsCurrency, $days);
            
            echo json_encode([
                'success' => true,
                'data' => $historicalData
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch historical data: ' . $e->getMessage()]);
        }
    }
    
    public function searchCoins() {
        header('Content-Type: application/json');
        
        $query = $_GET['query'] ?? '';
        
        if (empty($query)) {
            http_response_code(400);
            echo json_encode(['error' => 'Query parameter is required']);
            return;
        }
        
        try {
            $searchResults = $this->coinGeckoService->searchCoins($query);
            
            $formattedResults = array_map(function($coin) {
                return [
                    'id' => $coin['id'],
                    'name' => $coin['name'],
                    'symbol' => $coin['symbol'],
                    'market_cap_rank' => $coin['market_cap_rank'] ?? null,
                    'thumb' => $coin['thumb'] ?? null,
                    'large' => $coin['large'] ?? null
                ];
            }, array_slice($searchResults['coins'] ?? [], 0, 10));
            
            echo json_encode([
                'success' => true,
                'data' => $formattedResults
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to search coins: ' . $e->getMessage()]);
        }
    }
    
    public function updatePrices() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        try {
            $success = $this->coinGeckoService->updateExchangePrices();
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Prices updated successfully'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'No prices to update'
                ]);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to update prices: ' . $e->getMessage()]);
        }
    }
    
    public function getPriceAlerts() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $alerts = $db->fetchAll("
            SELECT pa.*, c.symbol, c.name
            FROM price_alerts pa
            JOIN cryptocurrencies c ON pa.currency_id = c.id
            WHERE pa.user_id = ? AND pa.is_active = 1
            ORDER BY pa.created_at DESC
        ", [$userId]);
        
        echo json_encode([
            'success' => true,
            'data' => $alerts
        ]);
    }
    
    public function createPriceAlert() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $required = ['symbol', 'price', 'condition'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                http_response_code(400);
                echo json_encode(['error' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        $validConditions = ['above', 'below'];
        if (!in_array($input['condition'], $validConditions)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid condition. Use "above" or "below"']);
            return;
        }
        
        try {
            $currency = Cryptocurrency::findBySymbol($input['symbol']);
            
            if (!$currency) {
                http_response_code(404);
                echo json_encode(['error' => 'Currency not found']);
                return;
            }
            
            $userId = Auth::user()['id'];
            $db = \CryptoExchange\Core\Database::getInstance();
            
            $alertId = $db->insert('price_alerts', [
                'user_id' => $userId,
                'currency_id' => $currency['id'],
                'target_price' => $input['price'],
                'condition' => $input['condition'],
                'is_active' => true,
                'created_at' => date('Y-m-d H:i:s')
            ]);
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'alert_id' => $alertId,
                    'message' => 'Price alert created successfully'
                ]
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create price alert: ' . $e->getMessage()]);
        }
    }
    
    public function deletePriceAlert($params) {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $userId = Auth::user()['id'];
        $alertId = $params['id'];
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            $success = $db->update('price_alerts', [
                'is_active' => false
            ], 'id = ? AND user_id = ?', [$alertId, $userId]);
            
            if ($success) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Price alert deleted successfully'
                ]);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Price alert not found']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete price alert: ' . $e->getMessage()]);
        }
    }
    
    public function checkPriceAlerts() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            // Get all active price alerts
            $alerts = $db->fetchAll("
                SELECT pa.*, c.symbol
                FROM price_alerts pa
                JOIN cryptocurrencies c ON pa.currency_id = c.id
                WHERE pa.is_active = 1 AND pa.triggered = 0
            ");
            
            $triggeredAlerts = [];
            
            foreach ($alerts as $alert) {
                $currentPrice = $this->coinGeckoService->getCachedPrice($alert['symbol']);
                
                if ($currentPrice) {
                    $triggered = false;
                    
                    if ($alert['condition'] === 'above' && $currentPrice['price'] >= $alert['target_price']) {
                        $triggered = true;
                    } elseif ($alert['condition'] === 'below' && $currentPrice['price'] <= $alert['target_price']) {
                        $triggered = true;
                    }
                    
                    if ($triggered) {
                        // Mark alert as triggered
                        $db->update('price_alerts', [
                            'triggered' => true,
                            'triggered_at' => date('Y-m-d H:i:s')
                        ], 'id = ?', [$alert['id']]);
                        
                        // Create notification
                        $db->insert('notifications', [
                            'user_id' => $alert['user_id'],
                            'type' => 'price_alert',
                            'title' => 'Price Alert Triggered',
                            'message' => "{$alert['symbol']} has reached {$currentPrice['price']} USD (your target was {$alert['target_price']} USD)",
                            'data' => json_encode([
                                'symbol' => $alert['symbol'],
                                'current_price' => $currentPrice['price'],
                                'target_price' => $alert['target_price'],
                                'condition' => $alert['condition']
                            ]),
                            'created_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        $triggeredAlerts[] = $alert;
                    }
                }
            }
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'triggered_count' => count($triggeredAlerts),
                    'triggered_alerts' => $triggeredAlerts
                ]
            ]);
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to check price alerts: ' . $e->getMessage()]);
        }
    }
}
