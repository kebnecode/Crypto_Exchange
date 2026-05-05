<?php
require_once __DIR__ . '/../vendor/autoload.php';

use CryptoExchange\Core\Router;
use CryptoExchange\Core\Auth;
use CryptoExchange\Controllers\AuthController;
use CryptoExchange\Controllers\TradingController;
use CryptoExchange\Controllers\WalletController;
use CryptoExchange\Controllers\AdminController;
use CryptoExchange\Controllers\MarketController;
use CryptoExchange\Controllers\TechnicalController;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$router = new Router();

$authController = new AuthController();
$tradingController = new TradingController();
$walletController = new WalletController();
$adminController = new AdminController();
$marketController = new MarketController();
$technicalController = new TechnicalController();

$router->get('/', function() {
    echo json_encode([
        'message' => 'CryptoExchange API v1.0.0',
        'status' => 'running',
        'timestamp' => date('Y-m-d H:i:s'),
        'features' => [
            'spot_trading' => true,
            'advanced_orders' => true,
            'wallet_management' => true,
            'admin_panel' => true,
            'technical_analysis' => true,
            'coingecko_integration' => true,
            'price_alerts' => true,
            'market_data' => true
        ]
    ]);
});

// Authentication routes
$router->post('/auth/login', [$authController, 'login']);
$router->post('/auth/register', [$authController, 'register']);
$router->get('/auth/profile', [$authController, 'profile']);
$router->put('/auth/profile', [$authController, 'updateProfile']);
$router->post('/auth/change-password', [$authController, 'changePassword']);
$router->post('/auth/logout', [$authController, 'logout']);

// Trading routes
$router->get('/trading/pairs', [$tradingController, 'getPairs']);
$router->get('/trading/pairs/:symbol', [$tradingController, 'getPair']);
$router->get('/trading/ticker/:symbol', [$tradingController, 'getTicker']);
$router->get('/trading/orderbook/:symbol', [$tradingController, 'getOrderBook']);
$router->get('/trading/trades/:symbol', [$tradingController, 'getRecentTrades']);
$router->get('/trading/chart/:symbol', [$tradingController, 'getMarketData']);

$router->post('/trading/orders', [$tradingController, 'createOrder']);
$router->delete('/trading/orders/:id', [$tradingController, 'cancelOrder']);
$router->get('/trading/orders', [$tradingController, 'getUserOrders']);
$router->get('/trading/orders/open', [$tradingController, 'getUserOpenOrders']);
$router->get('/trading/trades', [$tradingController, 'getUserTrades']);

// Wallet routes
$router->get('/wallet/balances', [$walletController, 'getWallets']);
$router->get('/wallet/balance/:symbol', [$walletController, 'getBalance']);
$router->get('/wallet/deposit/:symbol', [$walletController, 'getDepositAddress']);
$router->post('/wallet/deposit', [$walletController, 'createDeposit']);
$router->post('/wallet/withdraw', [$walletController, 'createWithdrawal']);
$router->get('/wallet/transactions', [$walletController, 'getTransactionHistory']);
$router->get('/wallet/total-balance', [$walletController, 'getTotalBalance']);

// Market data routes
$router->get('/market/global', [$marketController, 'getGlobalMarketData']);
$router->get('/market/top-coins', [$marketController, 'getTopCoins']);
$router->get('/market/trending', [$marketController, 'getTrendingCoins']);
$router->get('/market/coin/:id', [$marketController, 'getCoinDetails']);
$router->get('/market/historical/:id', [$marketController, 'getHistoricalData']);
$router->get('/market/search', [$marketController, 'searchCoins']);
$router->post('/market/prices/update', [$marketController, 'updatePrices']);

// Price alerts routes
$router->get('/market/alerts', [$marketController, 'getPriceAlerts']);
$router->post('/market/alerts', [$marketController, 'createPriceAlert']);
$router->delete('/market/alerts/:id', [$marketController, 'deletePriceAlert']);
$router->post('/market/alerts/check', [$marketController, 'checkPriceAlerts']);

// Technical analysis routes
$router->get('/trading/indicators/:symbol', [$technicalController, 'getIndicators']);
$router->get('/trading/technical-analysis/:symbol', [$technicalController, 'getTechnicalAnalysis']);
$router->get('/trading/signals', [$technicalController, 'getTradingSignals']);
$router->get('/trading/sentiment/:symbol', [$technicalController, 'getMarketSentiment']);
$router->get('/trading/volume-profile/:symbol', [$technicalController, 'getVolumeProfile']);
$router->get('/trading/support-resistance/:symbol', [$technicalController, 'getSupportResistance']);
$router->delete('/trading/indicators/cache', [$technicalController, 'clearIndicatorCache']);

// Admin routes
$router->get('/admin/dashboard', [$adminController, 'getDashboard']);
$router->get('/admin/users', [$adminController, 'getUsers']);
$router->put('/admin/users/:id/status', [$adminController, 'updateUserStatus']);
$router->get('/admin/orders', [$adminController, 'getOrders']);
$router->get('/admin/withdrawals', [$adminController, 'getWithdrawals']);
$router->post('/admin/withdrawals/:id/approve', [$adminController, 'approveWithdrawal']);
$router->post('/admin/withdrawals/:id/reject', [$adminController, 'rejectWithdrawal']);
$router->get('/admin/trading-pairs', [$adminController, 'getTradingPairs']);
$router->put('/admin/trading-pairs/:id', [$adminController, 'updateTradingPair']);
$router->get('/admin/cryptocurrencies', [$adminController, 'getCryptocurrencies']);
$router->put('/admin/cryptocurrencies/:id', [$adminController, 'updateCryptocurrency']);
$router->get('/admin/logs', [$adminController, 'getSystemLogs']);
$router->get('/admin/analytics', [$adminController, 'getAnalytics']);

$router->setNotFound(function() {
    http_response_code(404);
    echo json_encode([
        'error' => 'Endpoint not found',
        'available_endpoints' => [
            'authentication' => '/auth/*',
            'trading' => '/trading/*',
            'wallet' => '/wallet/*',
            'market' => '/market/*',
            'technical' => '/trading/indicators/*',
            'admin' => '/admin/*'
        ]
    ]);
});

$router->dispatch();
