<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Services\TechnicalAnalysisService;
use CryptoExchange\Models\TradingPair;

class TechnicalController {
    private $technicalService;
    
    public function __construct() {
        $this->technicalService = new TechnicalAnalysisService();
    }
    
    public function getIndicators($params) {
        header('Content-Type: application/json');
        
        $pairSymbol = $params['symbol'];
        $timeframe = $_GET['timeframe'] ?? '1h';
        $indicatorType = $_GET['indicator'] ?? 'all';
        
        try {
            $pair = TradingPair::findBySymbol($pairSymbol);
            
            if (!$pair) {
                http_response_code(404);
                echo json_encode(['error' => 'Trading pair not found']);
                return;
            }
            
            $indicators = [];
            
            switch ($indicatorType) {
                case 'rsi':
                    $rsi = $this->technicalService->calculateRSI($pair['id'], $timeframe);
                    if ($rsi) $indicators['rsi'] = $rsi;
                    break;
                    
                case 'macd':
                    $macd = $this->technicalService->calculateMACD($pair['id'], $timeframe);
                    if ($macd) $indicators['macd'] = $macd;
                    break;
                    
                case 'bollinger':
                    $bollinger = $this->technicalService->calculateBollingerBands($pair['id'], $timeframe);
                    if ($bollinger) $indicators['bollinger'] = $bollinger;
                    break;
                    
                case 'stochastic':
                    $stochastic = $this->technicalService->calculateStochastic($pair['id'], $timeframe);
                    if ($stochastic) $indicators['stochastic'] = $stochastic;
                    break;
                    
                case 'atr':
                    $atr = $this->technicalService->calculateATR($pair['id'], $timeframe);
                    if ($atr) $indicators['atr'] = $atr;
                    break;
                    
                case 'volume_profile':
                    $volumeProfile = $this->technicalService->calculateVolumeProfile($pair['id'], $timeframe);
                    if ($volumeProfile) $indicators['volume_profile'] = $volumeProfile;
                    break;
                    
                case 'all':
                default:
                    $rsi = $this->technicalService->calculateRSI($pair['id'], $timeframe);
                    $macd = $this->technicalService->calculateMACD($pair['id'], $timeframe);
                    $bollinger = $this->technicalService->calculateBollingerBands($pair['id'], $timeframe);
                    $stochastic = $this->technicalService->calculateStochastic($pair['id'], $timeframe);
                    $atr = $this->technicalService->calculateATR($pair['id'], $timeframe);
                    
                    if ($rsi) $indicators['rsi'] = $rsi;
                    if ($macd) $indicators['macd'] = $macd;
                    if ($bollinger) $indicators['bollinger'] = $bollinger;
                    if ($stochastic) $indicators['stochastic'] = $stochastic;
                    if ($atr) $indicators['atr'] = $atr;
                    break;
            }
            
            // Cache indicators
            foreach ($indicators as $type => $data) {
                $this->technicalService->cacheIndicators($pair['id'], $timeframe, $type, $data);
            }
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'pair' => $pairSymbol,
                    'timeframe' => $timeframe,
                    'indicators' => $indicators,
                    'timestamp' => time()
                ]
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to calculate indicators: ' . $e->getMessage()]);
        }
    }
    
    public function getTechnicalAnalysis($params) {
        header('Content-Type: application/json');
        
        $pairSymbol = $params['symbol'];
        $timeframe = $_GET['timeframe'] ?? '1h';
        
        try {
            $pair = TradingPair::findBySymbol($pairSymbol);
            
            if (!$pair) {
                http_response_code(404);
                echo json_encode(['error' => 'Trading pair not found']);
                return;
            }
            
            // Check for cached analysis
            $cached = $this->technicalService->getCachedIndicators($pair['id'], $timeframe, 'trading_signal', 5);
            
            if ($cached) {
                echo json_encode([
                    'success' => true,
                    'data' => json_decode($cached['indicator_data'], true),
                    'cached' => true
                ]);
                return;
            }
            
            // Generate new analysis
            $analysis = $this->technicalService->generateTradingSignal($pair['id'], $timeframe);
            
            // Cache the analysis
            $this->technicalService->cacheIndicators($pair['id'], $timeframe, 'trading_signal', $analysis);
            
            // Store signal in database
            $this->storeTradingSignal($pair['id'], $analysis);
            
            echo json_encode([
                'success' => true,
                'data' => $analysis,
                'cached' => false
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to generate analysis: ' . $e->getMessage()]);
        }
    }
    
    public function getTradingSignals() {
        header('Content-Type: application/json');
        
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        $symbol = $_GET['symbol'] ?? null;
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            $sql = "SELECT * FROM trading_signals WHERE is_active = 1";
            $params = [];
            
            if ($symbol) {
                $sql .= " AND symbol = ?";
                $params[] = $symbol;
            }
            
            $sql .= " ORDER BY created_at DESC LIMIT ?";
            $params[] = $limit;
            
            $signals = $db->fetchAll($sql, $params);
            
            echo json_encode([
                'success' => true,
                'data' => $signals
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch signals: ' . $e->getMessage()]);
        }
    }
    
    public function getMarketSentiment($params) {
        header('Content-Type: application/json');
        
        $symbol = $params['symbol'];
        $timeframe = $_GET['timeframe'] ?? '24h';
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            // Get recent sentiment data
            $sentiment = $db->fetchAll("
                SELECT * FROM market_sentiment
                WHERE symbol = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ?)
                ORDER BY created_at DESC
                LIMIT 24
            ", [$symbol, $timeframe]);
            
            if (empty($sentiment)) {
                // Generate sentiment if no data exists
                $sentiment = $this->generateMarketSentiment($symbol);
            }
            
            echo json_encode([
                'success' => true,
                'data' => [
                    'symbol' => $symbol,
                    'timeframe' => $timeframe,
                    'sentiment_data' => $sentiment,
                    'overall_sentiment' => $this->calculateOverallSentiment($sentiment)
                ]
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to fetch sentiment: ' . $e->getMessage()]);
        }
    }
    
    public function getVolumeProfile($params) {
        header('Content-Type: application/json');
        
        $pairSymbol = $params['symbol'];
        $timeframe = $_GET['timeframe'] ?? '1h';
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
        
        try {
            $pair = TradingPair::findBySymbol($pairSymbol);
            
            if (!$pair) {
                http_response_code(404);
                echo json_encode(['error' => 'Trading pair not found']);
                return;
            }
            
            $volumeProfile = $this->technicalService->calculateVolumeProfile($pair['id'], $timeframe, $limit);
            
            echo json_encode([
                'success' => true,
                'data' => $volumeProfile
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to calculate volume profile: ' . $e->getMessage()]);
        }
    }
    
    public function getSupportResistance($params) {
        header('Content-Type: application/json');
        
        $pairSymbol = $params['symbol'];
        $timeframe = $_GET['timeframe'] ?? '1h';
        $periods = isset($_GET['periods']) ? (int)$_GET['periods'] : 50;
        
        try {
            $pair = TradingPair::findBySymbol($pairSymbol);
            
            if (!$pair) {
                http_response_code(404);
                echo json_encode(['error' => 'Trading pair not found']);
                return;
            }
            
            $supportResistance = $this->calculateSupportResistance($pair['id'], $timeframe, $periods);
            
            echo json_encode([
                'success' => true,
                'data' => $supportResistance
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to calculate support/resistance: ' . $e->getMessage()]);
        }
    }
    
    private function storeTradingSignal($pairId, $analysis) {
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $pair = TradingPair::find($pairId);
        
        $db->insert('trading_signals', [
            'symbol' => $pair['symbol'],
            'signal_type' => $analysis['signal'],
            'confidence' => $analysis['confidence'],
            'strategy' => 'combined_technical',
            'price_at_signal' => $this->getCurrentPrice($pairId),
            'timeframe' => $_GET['timeframe'] ?? '1h',
            'expires_at' => date('Y-m-d H:i:s', time() + 3600), // 1 hour expiry
            'is_active' => true
        ]);
    }
    
    private function getCurrentPrice($pairId) {
        $db = \CryptoExchange\Core\Database::getInstance();
        
        $trade = $db->fetch("
            SELECT price FROM trades
            WHERE trading_pair_id = ?
            ORDER BY created_at DESC
            LIMIT 1
        ", [$pairId]);
        
        return $trade['price'] ?? 0;
    }
    
    private function generateMarketSentiment($symbol) {
        // Simplified sentiment generation
        // In production, this would use social media APIs, news analysis, etc.
        
        $sentiments = [];
        
        for ($i = 0; $i < 24; $i++) {
            $sentiments[] = [
                'fear_greed_index' => rand(20, 80),
                'social_sentiment' => (rand(-50, 50) / 100),
                'news_sentiment' => (rand(-30, 30) / 100),
                'technical_score' => (rand(30, 70) / 100),
                'overall_score' => (rand(30, 70) / 100),
                'created_at' => date('Y-m-d H:i:s', time() - ($i * 3600))
            ];
        }
        
        return $sentiments;
    }
    
    private function calculateOverallSentiment($sentiments) {
        if (empty($sentiments)) {
            return ['score' => 0.5, 'label' => 'Neutral'];
        }
        
        $latest = $sentiments[0];
        $score = $latest['overall_score'];
        
        if ($score > 0.6) {
            $label = 'Bullish';
        } elseif ($score < 0.4) {
            $label = 'Bearish';
        } else {
            $label = 'Neutral';
        }
        
        return [
            'score' => $score,
            'label' => $label,
            'fear_greed_index' => $latest['fear_greed_index'],
            'social_sentiment' => $latest['social_sentiment'],
            'news_sentiment' => $latest['news_sentiment'],
            'technical_score' => $latest['technical_score']
        ];
    }
    
    private function calculateSupportResistance($pairId, $timeframe, $periods) {
        $prices = $this->technicalService->getPrices($pairId, $timeframe, $periods);
        
        if (count($prices) < $periods) {
            return null;
        }
        
        // Simple pivot point calculation
        $high = max($prices);
        $low = min($prices);
        $close = end($prices);
        
        $pivot = ($high + $low + $close) / 3;
        
        $support1 = (2 * $pivot) - $high;
        $resistance1 = (2 * $pivot) - $low;
        
        $support2 = $pivot - ($high - $low);
        $resistance2 = $pivot + ($high - $low);
        
        return [
            'pivot' => $pivot,
            'support_levels' => [
                ['level' => 'S1', 'price' => $support1, 'strength' => 'medium'],
                ['level' => 'S2', 'price' => $support2, 'strength' => 'strong']
            ],
            'resistance_levels' => [
                ['level' => 'R1', 'price' => $resistance1, 'strength' => 'medium'],
                ['level' => 'R2', 'price' => $resistance2, 'strength' => 'strong']
            ],
            'current_price' => $close,
            'timeframe' => $timeframe
        ];
    }
    
    public function clearIndicatorCache() {
        header('Content-Type: application/json');
        
        Auth::requireRole('admin');
        
        try {
            $db = \CryptoExchange\Core\Database::getInstance();
            
            // Clear old cache entries
            $db->query("
                DELETE FROM technical_indicators
                WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ");
            
            echo json_encode([
                'success' => true,
                'message' => 'Indicator cache cleared successfully'
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to clear cache: ' . $e->getMessage()]);
        }
    }
}
