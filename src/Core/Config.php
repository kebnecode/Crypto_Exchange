<?php
namespace CryptoExchange\Core;

class Config {
    public static function get($key, $default = null) {
        $config = [
            'app' => [
                'name' => 'CryptoExchange',
                'version' => '1.0.0',
                'debug' => true,
                'timezone' => 'UTC',
                'base_url' => 'http://localhost:8000'
            ],
            'database' => [
                'host' => 'localhost',
                'name' => 'crypto_exchange',
                'username' => 'root',
                'password' => '',
                'charset' => 'utf8mb4',
                'options' => [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_EMULATE_PREPARES => false
                ]
            ],
            'security' => [
                'jwt_secret' => 'your-super-secret-jwt-key-change-in-production',
                'jwt_expiration' => 3600,
                'password_min_length' => 8,
                'max_login_attempts' => 5,
                'lockout_duration' => 900,
                '2fa_issuer' => 'CryptoExchange'
            ],
            'trading' => [
                'maker_fee' => 0.001,
                'taker_fee' => 0.002,
                'min_order_size' => 0.001,
                'max_order_size' => 1000000,
                'price_precision' => 8,
                'quantity_precision' => 8
            ],
            'api' => [
                'coingecko' => [
                    'base_url' => 'https://api.coingecko.com/api/v3',
                    'timeout' => 30
                ],
                'pusher' => [
                    'app_id' => 'your-pusher-app-id',
                    'key' => 'your-pusher-key',
                    'secret' => 'your-pusher-secret',
                    'cluster' => 'us2'
                ]
            ],
            'email' => [
                'smtp_host' => 'smtp.gmail.com',
                'smtp_port' => 587,
                'smtp_username' => 'your-email@gmail.com',
                'smtp_password' => 'your-app-password',
                'from_email' => 'noreply@cryptoexchange.com',
                'from_name' => 'CryptoExchange'
            ],
            'blockchain' => [
                'bitcoin' => [
                    'rpc_url' => 'https://blockchain.info',
                    'api_key' => 'your-bitcoin-api-key'
                ],
                'ethereum' => [
                    'rpc_url' => 'https://mainnet.infura.io/v3/your-infura-key',
                    'api_key' => 'your-ethereum-api-key'
                ]
            ]
        ];
        
        $keys = explode('.', $key);
        $value = $config;
        
        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return $default;
            }
            $value = $value[$k];
        }
        
        return $value;
    }
}
