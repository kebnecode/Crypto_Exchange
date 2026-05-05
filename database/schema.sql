CREATE DATABASE IF NOT EXISTS crypto_exchange;
USE crypto_exchange;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    two_factor_secret VARCHAR(32),
    two_factor_enabled BOOLEAN DEFAULT FALSE,
    email_verified BOOLEAN DEFAULT FALSE,
    kyc_verified BOOLEAN DEFAULT FALSE,
    kyc_document_path VARCHAR(255),
    referral_code VARCHAR(20) UNIQUE,
    referred_by INT,
    role ENUM('user', 'admin', 'moderator') DEFAULT 'user',
    status ENUM('active', 'suspended', 'banned') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP,
    login_attempts INT DEFAULT 0,
    locked_until TIMESTAMP NULL,
    FOREIGN KEY (referred_by) REFERENCES users(id)
);

-- Cryptocurrencies table
CREATE TABLE cryptocurrencies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(10) UNIQUE NOT NULL,
    name VARCHAR(50) NOT NULL,
    decimal_places INT DEFAULT 8,
    min_withdrawal DECIMAL(20,8) DEFAULT 0.00000001,
    withdrawal_fee DECIMAL(20,8) DEFAULT 0.00000001,
    is_active BOOLEAN DEFAULT TRUE,
    icon_url VARCHAR(255),
    contract_address VARCHAR(255),
    blockchain VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Trading pairs table
CREATE TABLE trading_pairs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    base_currency_id INT NOT NULL,
    quote_currency_id INT NOT NULL,
    symbol VARCHAR(20) UNIQUE NOT NULL,
    min_order_size DECIMAL(20,8) NOT NULL,
    max_order_size DECIMAL(20,8) DEFAULT 1000000,
    price_precision INT DEFAULT 8,
    quantity_precision INT DEFAULT 8,
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (base_currency_id) REFERENCES cryptocurrencies(id),
    FOREIGN KEY (quote_currency_id) REFERENCES cryptocurrencies(id)
);

-- User wallets table
CREATE TABLE user_wallets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    currency_id INT NOT NULL,
    balance DECIMAL(20,8) DEFAULT 0,
    frozen_balance DECIMAL(20,8) DEFAULT 0,
    address VARCHAR(255),
    private_key_encrypted TEXT,
    is_cold_storage BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    UNIQUE KEY unique_user_currency (user_id, currency_id)
);

-- Orders table
CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    trading_pair_id INT NOT NULL,
    type ENUM('market', 'limit', 'stop_limit', 'iceberg', 'trailing_stop') NOT NULL,
    side ENUM('buy', 'sell') NOT NULL,
    quantity DECIMAL(20,8) NOT NULL,
    price DECIMAL(20,8),
    stop_price DECIMAL(20,8),
    filled_quantity DECIMAL(20,8) DEFAULT 0,
    remaining_quantity DECIMAL(20,8) GENERATED ALWAYS AS (quantity - filled_quantity) STORED,
    status ENUM('pending', 'partial', 'filled', 'cancelled', 'rejected') DEFAULT 'pending',
    time_in_force ENUM('GTC', 'IOC', 'FOK') DEFAULT 'GTC',
    iceberg_display_quantity DECIMAL(20,8),
    trailing_stop_percentage DECIMAL(10,4),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    INDEX idx_status (status),
    INDEX idx_pair_status (trading_pair_id, status),
    INDEX idx_price (price),
    INDEX idx_created (created_at)
);

-- Trades table
CREATE TABLE trades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buy_order_id INT NOT NULL,
    sell_order_id INT NOT NULL,
    trading_pair_id INT NOT NULL,
    price DECIMAL(20,8) NOT NULL,
    quantity DECIMAL(20,8) NOT NULL,
    total DECIMAL(20,8) GENERATED ALWAYS AS (price * quantity) STORED,
    buyer_fee DECIMAL(20,8) DEFAULT 0,
    seller_fee DECIMAL(20,8) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (buy_order_id) REFERENCES orders(id),
    FOREIGN KEY (sell_order_id) REFERENCES orders(id),
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    INDEX idx_pair_created (trading_pair_id, created_at),
    INDEX idx_buy_order (buy_order_id),
    INDEX idx_sell_order (sell_order_id)
);

-- Deposits table
CREATE TABLE deposits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    currency_id INT NOT NULL,
    amount DECIMAL(20,8) NOT NULL,
    tx_hash VARCHAR(255) UNIQUE,
    from_address VARCHAR(255),
    to_address VARCHAR(255) NOT NULL,
    confirmations INT DEFAULT 0,
    required_confirmations INT DEFAULT 3,
    status ENUM('pending', 'confirmed', 'completed', 'failed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_user_status (user_id, status),
    INDEX idx_tx_hash (tx_hash)
);

-- Withdrawals table
CREATE TABLE withdrawals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    currency_id INT NOT NULL,
    amount DECIMAL(20,8) NOT NULL,
    fee DECIMAL(20,8) NOT NULL,
    to_address VARCHAR(255) NOT NULL,
    tx_hash VARCHAR(255),
    status ENUM('pending', 'processing', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
    admin_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_user_status (user_id, status)
);

-- Staking table
CREATE TABLE staking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    currency_id INT NOT NULL,
    amount DECIMAL(20,8) NOT NULL,
    apy DECIMAL(5,2) NOT NULL,
    start_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    end_date TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    rewards_earned DECIMAL(20,8) DEFAULT 0,
    last_reward_calculation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_user_active (user_id, is_active)
);

-- Referral rewards table
CREATE TABLE referral_rewards (
    id INT AUTO_INCREMENT PRIMARY KEY,
    referrer_id INT NOT NULL,
    referred_user_id INT NOT NULL,
    trading_volume DECIMAL(20,8) DEFAULT 0,
    reward_amount DECIMAL(20,8) DEFAULT 0,
    reward_type ENUM('signup', 'trading_fee', 'deposit_bonus') NOT NULL,
    status ENUM('pending', 'paid', 'expired') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    paid_at TIMESTAMP NULL,
    FOREIGN KEY (referrer_id) REFERENCES users(id),
    FOREIGN KEY (referred_user_id) REFERENCES users(id),
    INDEX idx_referrer_status (referrer_id, status)
);

-- Trading competitions table
CREATE TABLE trading_competitions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    start_date TIMESTAMP NOT NULL,
    end_date TIMESTAMP NOT NULL,
    prize_pool DECIMAL(20,8) NOT NULL,
    participation_fee DECIMAL(20,8) DEFAULT 0,
    max_participants INT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Competition participants table
CREATE TABLE competition_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    competition_id INT NOT NULL,
    user_id INT NOT NULL,
    trading_volume DECIMAL(20,8) DEFAULT 0,
    profit_loss DECIMAL(20,8) DEFAULT 0,
    rank INT,
    prize_won DECIMAL(20,8) DEFAULT 0,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (competition_id) REFERENCES trading_competitions(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    UNIQUE KEY unique_competition_user (competition_id, user_id)
);

-- API keys table
CREATE TABLE api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    key_name VARCHAR(50) NOT NULL,
    api_key VARCHAR(64) UNIQUE NOT NULL,
    api_secret VARCHAR(128) NOT NULL,
    permissions JSON,
    is_active BOOLEAN DEFAULT TRUE,
    last_used TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_active (user_id, is_active)
);

-- Notifications table
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('order', 'trade', 'deposit', 'withdrawal', 'security', 'promotion') NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_read (user_id, is_read),
    INDEX idx_type (type)
);

-- Audit log table
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_action (user_id, action),
    INDEX idx_created (created_at)
);

-- Market data table
CREATE TABLE market_data (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trading_pair_id INT NOT NULL,
    open_price DECIMAL(20,8) NOT NULL,
    high_price DECIMAL(20,8) NOT NULL,
    low_price DECIMAL(20,8) NOT NULL,
    close_price DECIMAL(20,8) NOT NULL,
    volume DECIMAL(20,8) NOT NULL,
    timeframe ENUM('1m', '5m', '15m', '30m', '1h', '4h', '1d', '1w', '1M') NOT NULL,
    timestamp TIMESTAMP NOT NULL,
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    UNIQUE KEY unique_pair_timeframe_timestamp (trading_pair_id, timeframe, timestamp),
    INDEX idx_pair_timestamp (trading_pair_id, timestamp)
);

-- Liquidity pools table
CREATE TABLE liquidity_pools (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token1_id INT NOT NULL,
    token2_id INT NOT NULL,
    total_supply DECIMAL(20,8) NOT NULL,
    reserve1 DECIMAL(20,8) NOT NULL,
    reserve2 DECIMAL(20,8) NOT NULL,
    fee_percentage DECIMAL(5,4) DEFAULT 0.003,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (token1_id) REFERENCES cryptocurrencies(id),
    FOREIGN KEY (token2_id) REFERENCES cryptocurrencies(id),
    UNIQUE KEY unique_pair (token1_id, token2_id)
);

-- Liquidity positions table
CREATE TABLE liquidity_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    pool_id INT NOT NULL,
    liquidity DECIMAL(20,8) NOT NULL,
    token1_amount DECIMAL(20,8) NOT NULL,
    token2_amount DECIMAL(20,8) NOT NULL,
    rewards_earned DECIMAL(20,8) DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (pool_id) REFERENCES liquidity_pools(id),
    INDEX idx_user_active (user_id, is_active)
);

-- Trading bots table
CREATE TABLE trading_bots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    strategy ENUM('grid', 'dca', 'ma_crossover', 'rsi', 'bollinger', 'custom') NOT NULL,
    trading_pair_id INT NOT NULL,
    parameters JSON NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    total_trades INT DEFAULT 0,
    profit_loss DECIMAL(20,8) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_run TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    INDEX idx_user_active (user_id, is_active)
);

-- Social trading table
CREATE TABLE social_trading (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trader_id INT NOT NULL,
    follower_id INT NOT NULL,
    is_copying BOOLEAN DEFAULT TRUE,
    copy_percentage DECIMAL(5,2) DEFAULT 100,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    stopped_at TIMESTAMP NULL,
    FOREIGN KEY (trader_id) REFERENCES users(id),
    FOREIGN KEY (follower_id) REFERENCES users(id),
    UNIQUE KEY unique_trader_follower (trader_id, follower_id),
    INDEX idx_follower_active (follower_id, is_copying)
);

-- Margin trading table
CREATE TABLE margin_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    trading_pair_id INT NOT NULL,
    type ENUM('long', 'short') NOT NULL,
    size DECIMAL(20,8) NOT NULL,
    leverage DECIMAL(5,2) NOT NULL,
    entry_price DECIMAL(20,8) NOT NULL,
    current_price DECIMAL(20,8),
    margin_used DECIMAL(20,8) NOT NULL,
    liquidation_price DECIMAL(20,8),
    funding_rate DECIMAL(10,6),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    INDEX idx_user_active (user_id, is_active)
);

-- Insert sample cryptocurrencies
INSERT INTO cryptocurrencies (symbol, name, decimal_places, min_withdrawal, withdrawal_fee) VALUES
('BTC', 'Bitcoin', 8, 0.0001, 0.0005),
('ETH', 'Ethereum', 18, 0.001, 0.005),
('USDT', 'Tether', 6, 1, 1),
('BNB', 'Binance Coin', 8, 0.01, 0.1),
('ADA', 'Cardano', 6, 1, 0.3),
('DOT', 'Polkadot', 10, 0.1, 0.1),
('SOL', 'Solana', 9, 0.01, 0.01),
('XRP', 'Ripple', 6, 1, 0.25);

-- Insert sample trading pairs
INSERT INTO trading_pairs (base_currency_id, quote_currency_id, symbol, min_order_size, max_order_size, price_precision, quantity_precision) VALUES
(1, 3, 'BTC/USDT', 0.0001, 100, 2, 8),
(2, 3, 'ETH/USDT', 0.001, 1000, 2, 8),
(1, 2, 'BTC/ETH', 0.0001, 50, 5, 8),
(4, 3, 'BNB/USDT', 0.01, 10000, 2, 8),
(5, 3, 'ADA/USDT', 1, 100000, 4, 6),
(6, 3, 'DOT/USDT', 0.1, 10000, 3, 10),
(7, 3, 'SOL/USDT', 0.01, 10000, 2, 9),
(8, 3, 'XRP/USDT', 1, 100000, 4, 6);

-- Create admin user
INSERT INTO users (username, email, password_hash, role, email_verified, kyc_verified) VALUES
('admin', 'admin@cryptoexchange.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', TRUE, TRUE);
