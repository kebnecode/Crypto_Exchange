<?php
namespace CryptoExchange\Services;

use CryptoExchange\Core\Database;

class TechnicalAnalysisService {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function calculateRSI($pairId, $timeframe = '1h', $period = 14) {
        $prices = $this->getPrices($pairId, $timeframe, $period + 1);
        
        if (count($prices) < $period + 1) {
            return null;
        }
        
        $gains = [];
        $losses = [];
        
        for ($i = 1; $i < count($prices); $i++) {
            $change = $prices[$i] - $prices[$i - 1];
            
            if ($change > 0) {
                $gains[] = $change;
                $losses[] = 0;
            } else {
                $gains[] = 0;
                $losses[] = abs($change);
            }
        }
        
        $avgGain = array_sum(array_slice($gains, 0, $period)) / $period;
        $avgLoss = array_sum(array_slice($losses, 0, $period)) / $period;
        
        $rs = $avgLoss === 0 ? 100 : $avgGain / $avgLoss;
        $rsi = 100 - (100 / (1 + $rs));
        
        return [
            'value' => round($rsi, 2),
            'signal' => $this->getRSISignal($rsi),
            'timestamp' => end($prices)
        ];
    }
    
    public function calculateMACD($pairId, $timeframe = '1h', $fastPeriod = 12, $slowPeriod = 26, $signalPeriod = 9) {
        $prices = $this->getPrices($pairId, $timeframe, $slowPeriod + $signalPeriod);
        
        if (count($prices) < $slowPeriod + $signalPeriod) {
            return null;
        }
        
        $emaFast = $this->calculateEMA($prices, $fastPeriod);
        $emaSlow = $this->calculateEMA($prices, $slowPeriod);
        
        $macdLine = [];
        for ($i = 0; $i < count($emaFast); $i++) {
            $macdLine[] = $emaFast[$i] - $emaSlow[$i];
        }
        
        $signalLine = $this->calculateEMA($macdLine, $signalPeriod);
        $histogram = [];
        
        for ($i = 0; $i < count($signalLine); $i++) {
            $histogram[] = $macdLine[$i + count($emaFast) - count($signalLine)] - $signalLine[$i];
        }
        
        $currentMACD = end($macdLine);
        $currentSignal = end($signalLine);
        $currentHistogram = end($histogram);
        
        return [
            'macd' => round($currentMACD, 8),
            'signal' => round($currentSignal, 8),
            'histogram' => round($currentHistogram, 8),
            'signal_type' => $this->getMACDSignal($currentMACD, $currentSignal, $currentHistogram),
            'timestamp' => end($prices)
        ];
    }
    
    public function calculateBollingerBands($pairId, $timeframe = '1h', $period = 20, $stdDev = 2) {
        $prices = $this->getPrices($pairId, $timeframe, $period);
        
        if (count($prices) < $period) {
            return null;
        }
        
        $sma = array_sum($prices) / $period;
        $squaredDiffs = array_map(function($price) use ($sma) {
            return pow($price - $sma, 2);
        }, $prices);
        
        $variance = array_sum($squaredDiffs) / $period;
        $standardDeviation = sqrt($variance);
        
        $upperBand = $sma + ($standardDeviation * $stdDev);
        $lowerBand = $sma - ($standardDeviation * $stdDev);
        $currentPrice = end($prices);
        
        return [
            'upper' => round($upperBand, 8),
            'middle' => round($sma, 8),
            'lower' => round($lowerBand, 8),
            'current_price' => $currentPrice,
            'bandwidth' => round(($upperBand - $lowerBand) / $middle * 100, 2),
            'position' => $this->getBollingerPosition($currentPrice, $upperBand, $middle, $lowerBand),
            'signal' => $this->getBollingerSignal($currentPrice, $upperBand, $lowerBand),
            'timestamp' => end($prices)
        ];
    }
    
    public function calculateStochastic($pairId, $timeframe = '1h', $kPeriod = 14, $dPeriod = 3) {
        $candles = $this->getCandles($pairId, $timeframe, $kPeriod + $dPeriod);
        
        if (count($candles) < $kPeriod + $dPeriod) {
            return null;
        }
        
        $kValues = [];
        
        for ($i = $kPeriod - 1; $i < count($candles); $i++) {
            $periodCandles = array_slice($candles, $i - $kPeriod + 1, $kPeriod);
            $highs = array_column($periodCandles, 'high');
            $lows = array_column($periodCandles, 'low');
            
            $highestHigh = max($highs);
            $lowestLow = min($lows);
            $currentClose = $candles[$i]['close'];
            
            if ($highestHigh === $lowestLow) {
                $k = 50;
            } else {
                $k = (($currentClose - $lowestLow) / ($highestHigh - $lowestLow)) * 100;
            }
            
            $kValues[] = $k;
        }
        
        $dValues = $this->calculateSMA($kValues, $dPeriod);
        
        return [
            'k' => round(end($kValues), 2),
            'd' => round(end($dValues), 2),
            'signal' => $this->getStochasticSignal(end($kValues), end($dValues)),
            'timestamp' => end($candles)['timestamp']
        ];
    }
    
    public function calculateATR($pairId, $timeframe = '1h', $period = 14) {
        $candles = $this->getCandles($pairId, $timeframe, $period + 1);
        
        if (count($candles) < $period + 1) {
            return null;
        }
        
        $trueRanges = [];
        
        for ($i = 1; $i < count($candles); $i++) {
            $high = $candles[$i]['high'];
            $low = $candles[$i]['low'];
            $prevClose = $candles[$i - 1]['close'];
            
            $tr1 = $high - $low;
            $tr2 = abs($high - $prevClose);
            $tr3 = abs($low - $prevClose);
            
            $trueRanges[] = max($tr1, $tr2, $tr3);
        }
        
        $atr = array_sum(array_slice($trueRanges, 0, $period)) / $period;
        
        return [
            'value' => round($atr, 8),
            'timestamp' => end($candles)['timestamp']
        ];
    }
    
    public function calculateVolumeProfile($pairId, $timeframe = '1h', $limit = 100) {
        $candles = $this->getCandles($pairId, $timeframe, $limit);
        
        if (count($candles) === 0) {
            return null;
        }
        
        $volumeProfile = [];
        $priceLevels = [];
        
        foreach ($candles as $candle) {
            $price = round($candle['close'], 2);
            
            if (!isset($volumeProfile[$price])) {
                $volumeProfile[$price] = 0;
            }
            
            $volumeProfile[$price] += $candle['volume'];
            $priceLevels[] = $price;
        }
        
        arsort($volumeProfile);
        
        $totalVolume = array_sum($volumeProfile);
        $pocPrice = array_key_first($volumeProfile);
        $pocVolume = $volumeProfile[$pocPrice];
        
        $vahRange = $this->calculateValueArea($volumeProfile, 0.68);
        $valRange = $this->calculateValueArea($volumeProfile, 0.95);
        
        return [
            'profile' => $volumeProfile,
            'poc' => [
                'price' => $pocPrice,
                'volume' => $pocVolume,
                'percentage' => round(($pocVolume / $totalVolume) * 100, 2)
            ],
            'value_area_high' => $vahRange['high'],
            'value_area_low' => $vahRange['low'],
            'value_area_volume' => $vahRange['volume'],
            'total_volume' => $totalVolume,
            'price_range' => [
                'high' => max($priceLevels),
                'low' => min($priceLevels)
            ],
            'timestamp' => end($candles)['timestamp']
        ];
    }
    
    public function generateTradingSignal($pairId, $timeframe = '1h') {
        $indicators = [];
        
        // Calculate multiple indicators
        $rsi = $this->calculateRSI($pairId, $timeframe);
        $macd = $this->calculateMACD($pairId, $timeframe);
        $bollinger = $this->calculateBollingerBands($pairId, $timeframe);
        $stochastic = $this->calculateStochastic($pairId, $timeframe);
        $atr = $this->calculateATR($pairId, $timeframe);
        
        if ($rsi) $indicators['rsi'] = $rsi;
        if ($macd) $indicators['macd'] = $macd;
        if ($bollinger) $indicators['bollinger'] = $bollinger;
        if ($stochastic) $indicators['stochastic'] = $stochastic;
        if ($atr) $indicators['atr'] = $atr;
        
        // Generate combined signal
        $signals = [];
        
        if ($rsi && $rsi['signal'] !== 'hold') {
            $signals[] = ['type' => $rsi['signal'], 'strength' => 0.3, 'source' => 'RSI'];
        }
        
        if ($macd && $macd['signal_type'] !== 'neutral') {
            $signals[] = ['type' => $macd['signal_type'], 'strength' => 0.4, 'source' => 'MACD'];
        }
        
        if ($bollinger && $bollinger['signal'] !== 'hold') {
            $signals[] = ['type' => $bollinger['signal'], 'strength' => 0.2, 'source' => 'Bollinger'];
        }
        
        if ($stochastic && $stochastic['signal'] !== 'hold') {
            $signals[] = ['type' => $stochastic['signal'], 'strength' => 0.1, 'source' => 'Stochastic'];
        }
        
        // Combine signals
        $combinedSignal = $this->combineSignals($signals);
        
        return [
            'signal' => $combinedSignal['type'],
            'confidence' => $combinedSignal['confidence'],
            'indicators' => $indicators,
            'recommendations' => $this->generateRecommendations($combinedSignal, $indicators, $atr),
            'timestamp' => time()
        ];
    }
    
    private function getPrices($pairId, $timeframe, $limit) {
        $timeframes = [
            '1m' => 'INTERVAL 1 MINUTE',
            '5m' => 'INTERVAL 5 MINUTE',
            '15m' => 'INTERVAL 15 MINUTE',
            '30m' => 'INTERVAL 30 MINUTE',
            '1h' => 'INTERVAL 1 HOUR',
            '4h' => 'INTERVAL 4 HOUR',
            '1d' => 'INTERVAL 1 DAY'
        ];
        
        $interval = $timeframes[$timeframe] ?? 'INTERVAL 1 HOUR';
        
        $data = $this->db->fetchAll("
            SELECT close_price as price
            FROM market_data
            WHERE trading_pair_id = ? AND timeframe = ?
            ORDER BY timestamp DESC
            LIMIT ?
        ", [$pairId, $timeframe, $limit]);
        
        return array_reverse(array_column($data, 'price'));
    }
    
    private function getCandles($pairId, $timeframe, $limit) {
        $data = $this->db->fetchAll("
            SELECT timestamp, open_price, high_price, low_price, close_price, volume
            FROM market_data
            WHERE trading_pair_id = ? AND timeframe = ?
            ORDER BY timestamp DESC
            LIMIT ?
        ", [$pairId, $timeframe, $limit]);
        
        return array_reverse($data);
    }
    
    private function calculateEMA($prices, $period) {
        if (count($prices) < $period) {
            return [];
        }
        
        $multiplier = 2 / ($period + 1);
        $ema = [];
        
        // Start with SMA
        $sma = array_sum(array_slice($prices, 0, $period)) / $period;
        $ema[] = $sma;
        
        // Calculate EMA for remaining prices
        for ($i = $period; $i < count($prices); $i++) {
            $currentEMA = ($prices[$i] * $multiplier) + (end($ema) * (1 - $multiplier));
            $ema[] = $currentEMA;
        }
        
        return $ema;
    }
    
    private function calculateSMA($values, $period) {
        if (count($values) < $period) {
            return [];
        }
        
        $sma = [];
        
        for ($i = $period - 1; $i < count($values); $i++) {
            $slice = array_slice($values, $i - $period + 1, $period);
            $sma[] = array_sum($slice) / $period;
        }
        
        return $sma;
    }
    
    private function getRSISignal($rsi) {
        if ($rsi > 70) return 'sell';
        if ($rsi < 30) return 'buy';
        return 'hold';
    }
    
    private function getMACDSignal($macd, $signal, $histogram) {
        if ($macd > $signal && $histogram > 0) return 'buy';
        if ($macd < $signal && $histogram < 0) return 'sell';
        return 'neutral';
    }
    
    private function getBollingerPosition($price, $upper, $middle, $lower) {
        if ($price > $upper) return 'above_upper';
        if ($price < $lower) return 'below_lower';
        if ($price > $middle) return 'upper_half';
        return 'lower_half';
    }
    
    private function getBollingerSignal($price, $upper, $lower) {
        if ($price > $upper) return 'sell';
        if ($price < $lower) return 'buy';
        return 'hold';
    }
    
    private function getStochasticSignal($k, $d) {
        if ($k > 80 && $d > 80) return 'sell';
        if ($k < 20 && $d < 20) return 'buy';
        if ($k > $d && $k < 80) return 'buy';
        if ($k < $d && $k > 20) return 'sell';
        return 'hold';
    }
    
    private function calculateValueArea($volumeProfile, $targetPercentage) {
        $totalVolume = array_sum($volumeProfile);
        $targetVolume = $totalVolume * $targetPercentage;
        
        $sortedPrices = array_keys($volumeProfile);
        sort($sortedPrices);
        
        $currentVolume = 0;
        $lowPrice = null;
        $highPrice = null;
        
        // Start from POC and expand outward
        $pocPrice = array_key_first($volumeProfile);
        $currentVolume = $volumeProfile[$pocPrice];
        $lowPrice = $pocPrice;
        $highPrice = $pocPrice;
        
        $prices = $sortedPrices;
        $pocIndex = array_search($pocPrice, $prices);
        
        $lowerIndex = $pocIndex - 1;
        $upperIndex = $pocIndex + 1;
        
        while ($currentVolume < $targetVolume && ($lowerIndex >= 0 || $upperIndex < count($prices))) {
            $lowerVolume = $lowerIndex >= 0 ? $volumeProfile[$prices[$lowerIndex]] : 0;
            $upperVolume = $upperIndex < count($prices) ? $volumeProfile[$prices[$upperIndex]] : 0;
            
            if ($lowerVolume >= $upperVolume && $lowerIndex >= 0) {
                $currentVolume += $lowerVolume;
                $lowPrice = $prices[$lowerIndex];
                $lowerIndex--;
            } elseif ($upperIndex < count($prices)) {
                $currentVolume += $upperVolume;
                $highPrice = $prices[$upperIndex];
                $upperIndex++;
            } else {
                $currentVolume += $lowerVolume;
                $lowPrice = $prices[$lowerIndex];
                $lowerIndex--;
            }
        }
        
        return [
            'high' => $highPrice,
            'low' => $lowPrice,
            'volume' => $currentVolume
        ];
    }
    
    private function combineSignals($signals) {
        if (empty($signals)) {
            return ['type' => 'hold', 'confidence' => 0];
        }
        
        $buyStrength = 0;
        $sellStrength = 0;
        
        foreach ($signals as $signal) {
            if ($signal['type'] === 'buy') {
                $buyStrength += $signal['strength'];
            } elseif ($signal['type'] === 'sell') {
                $sellStrength += $signal['strength'];
            }
        }
        
        if ($buyStrength > $sellStrength) {
            return [
                'type' => 'buy',
                'confidence' => round($buyStrength * 100, 2),
                'sources' => array_filter($signals, fn($s) => $s['type'] === 'buy')
            ];
        } elseif ($sellStrength > $buyStrength) {
            return [
                'type' => 'sell',
                'confidence' => round($sellStrength * 100, 2),
                'sources' => array_filter($signals, fn($s) => $s['type'] === 'sell')
            ];
        } else {
            return ['type' => 'hold', 'confidence' => 0];
        }
    }
    
    private function generateRecommendations($signal, $indicators, $atr) {
        $recommendations = [];
        
        if ($signal['type'] === 'buy') {
            $recommendations[] = 'Consider entering a long position';
            
            if ($atr && $atr['value'] > 0) {
                $stopLoss = round($atr['value'] * 2, 8);
                $recommendations[] = "Set stop loss at approximately {$stopLoss} below entry";
            }
            
            if (isset($indicators['rsi']) && $indicators['rsi']['value'] < 30) {
                $recommendations[] = 'RSI indicates oversold conditions - strong buy signal';
            }
        } elseif ($signal['type'] === 'sell') {
            $recommendations[] = 'Consider entering a short position or taking profits';
            
            if ($atr && $atr['value'] > 0) {
                $stopLoss = round($atr['value'] * 2, 8);
                $recommendations[] = "Set stop loss at approximately {$stopLoss} above entry";
            }
            
            if (isset($indicators['rsi']) && $indicators['rsi']['value'] > 70) {
                $recommendations[] = 'RSI indicates overbought conditions - strong sell signal';
            }
        } else {
            $recommendations[] = 'Market appears to be in consolidation phase';
            $recommendations[] = 'Wait for clearer signals before entering positions';
        }
        
        // Risk management recommendations
        $recommendations[] = 'Use proper position sizing (1-2% risk per trade)';
        $recommendations[] = 'Consider market conditions and news events';
        
        return $recommendations;
    }
    
    public function cacheIndicators($pairId, $timeframe, $indicatorType, $data) {
        $this->db->insert('technical_indicators', [
            'trading_pair_id' => $pairId,
            'timeframe' => $timeframe,
            'indicator_type' => $indicatorType,
            'indicator_data' => json_encode($data),
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
    
    public function getCachedIndicators($pairId, $timeframe, $indicatorType, $minutes = 5) {
        $cutoffTime = date('Y-m-d H:i:s', time() - ($minutes * 60));
        
        return $this->db->fetch("
            SELECT indicator_data
            FROM technical_indicators
            WHERE trading_pair_id = ? AND timeframe = ? AND indicator_type = ? AND timestamp > ?
            ORDER BY timestamp DESC
            LIMIT 1
        ", [$pairId, $timeframe, $indicatorType, $cutoffTime]);
    }
}
