-- Additional schema updates for new features

-- Price alerts table
CREATE TABLE IF NOT EXISTS price_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    currency_id INT NOT NULL,
    target_price DECIMAL(20,8) NOT NULL,
    condition ENUM('above', 'below') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    triggered BOOLEAN DEFAULT FALSE,
    triggered_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_user_active (user_id, is_active, triggered)
);

-- Price updates table for tracking external API updates
CREATE TABLE IF NOT EXISTS price_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    currency_id INT NOT NULL,
    price DECIMAL(20,8) NOT NULL,
    source VARCHAR(50) DEFAULT 'coingecko',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_currency_time (currency_id, created_at)
);

-- Portfolio snapshots for tracking user portfolio value over time
CREATE TABLE IF NOT EXISTS portfolio_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    total_value_usd DECIMAL(20,8) NOT NULL,
    btc_value DECIMAL(20,8) DEFAULT 0,
    eth_value DECIMAL(20,8) DEFAULT 0,
    snapshot_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_time (user_id, created_at)
);

-- Trading signals table
CREATE TABLE IF NOT EXISTS trading_signals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(20) NOT NULL,
    signal_type ENUM('buy', 'sell', 'hold') NOT NULL,
    confidence DECIMAL(5,2) NOT NULL,
    strategy VARCHAR(50) NOT NULL,
    price_at_signal DECIMAL(20,8) NOT NULL,
    target_price DECIMAL(20,8),
    stop_loss DECIMAL(20,8),
    timeframe VARCHAR(10) DEFAULT '1h',
    expires_at TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_symbol_active (symbol, is_active),
    INDEX idx_created (created_at)
);

-- Market sentiment data
CREATE TABLE IF NOT EXISTS market_sentiment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(20) NOT NULL,
    fear_greed_index INT,
    social_sentiment DECIMAL(5,2),
    news_sentiment DECIMAL(5,2),
    technical_score DECIMAL(5,2),
    overall_score DECIMAL(5,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_symbol_time (symbol, created_at)
);

-- Technical indicators cache
CREATE TABLE IF NOT EXISTS technical_indicators (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trading_pair_id INT NOT NULL,
    timeframe VARCHAR(10) NOT NULL,
    indicator_type VARCHAR(20) NOT NULL,
    indicator_data JSON NOT NULL,
    timestamp TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trading_pair_id) REFERENCES trading_pairs(id),
    UNIQUE KEY unique_pair_timeframe_indicator (trading_pair_id, timeframe, indicator_type, timestamp),
    INDEX idx_pair_timeframe (trading_pair_id, timeframe)
);

-- Futures contracts table
CREATE TABLE IF NOT EXISTS futures_contracts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    symbol VARCHAR(20) UNIQUE NOT NULL,
    base_currency_id INT NOT NULL,
    quote_currency_id INT NOT NULL,
    contract_type ENUM('perpetual', 'monthly', 'quarterly') NOT NULL,
    leverage_max DECIMAL(5,2) DEFAULT 20,
    funding_rate DECIMAL(10,6),
    mark_price DECIMAL(20,8),
    index_price DECIMAL(20,8),
    open_interest DECIMAL(20,8),
    volume_24h DECIMAL(20,8),
    is_active BOOLEAN DEFAULT TRUE,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (base_currency_id) REFERENCES cryptocurrencies(id),
    FOREIGN KEY (quote_currency_id) REFERENCES cryptocurrencies(id),
    INDEX idx_symbol (symbol),
    INDEX idx_active (is_active)
);

-- Futures positions table
CREATE TABLE IF NOT EXISTS futures_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    contract_id INT NOT NULL,
    side ENUM('long', 'short') NOT NULL,
    size DECIMAL(20,8) NOT NULL,
    leverage DECIMAL(5,2) NOT NULL,
    entry_price DECIMAL(20,8) NOT NULL,
    mark_price DECIMAL(20,8),
    unrealized_pnl DECIMAL(20,8) DEFAULT 0,
    realized_pnl DECIMAL(20,8) DEFAULT 0,
    margin_used DECIMAL(20,8) NOT NULL,
    liquidation_price DECIMAL(20,8),
    funding_rate DECIMAL(10,6),
    last_funding_time TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (contract_id) REFERENCES futures_contracts(id),
    INDEX idx_user_active (user_id, is_active),
    INDEX idx_contract (contract_id)
);

-- Copy trading settings
CREATE TABLE IF NOT EXISTS copy_trading_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trader_id INT NOT NULL,
    is_public BOOLEAN DEFAULT FALSE,
    min_copy_amount DECIMAL(20,8) DEFAULT 0.001,
    max_copy_amount DECIMAL(20,8) DEFAULT 100,
    copy_fee_percentage DECIMAL(5,2) DEFAULT 1.0,
    allow_copy BOOLEAN DEFAULT TRUE,
    performance_stats JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (trader_id) REFERENCES users(id),
    UNIQUE KEY unique_trader (trader_id)
);

-- DeFi protocols table
CREATE TABLE IF NOT EXISTS defi_protocols (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    symbol VARCHAR(20) NOT NULL,
    blockchain VARCHAR(50) NOT NULL,
    protocol_type ENUM('lending', 'staking', 'yield_farming', 'liquidity_mining', 'bridge') NOT NULL,
    tvl DECIMAL(30,8) DEFAULT 0,
    apr DECIMAL(10,4) DEFAULT 0,
    apy DECIMAL(10,4) DEFAULT 0,
    risk_level ENUM('low', 'medium', 'high') DEFAULT 'medium',
    contract_address VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type_active (protocol_type, is_active),
    INDEX idx_blockchain (blockchain)
);

-- DeFi user positions
CREATE TABLE IF NOT EXISTS defi_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    protocol_id INT NOT NULL,
    amount DECIMAL(20,8) NOT NULL,
    value_usd DECIMAL(20,8) DEFAULT 0,
    rewards_earned DECIMAL(20,8) DEFAULT 0,
    start_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    end_date TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (protocol_id) REFERENCES defi_protocols(id),
    INDEX idx_user_active (user_id, is_active),
    INDEX idx_protocol (protocol_id)
);

-- Mobile API tokens
CREATE TABLE IF NOT EXISTS mobile_api_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    device_id VARCHAR(255) NOT NULL,
    device_name VARCHAR(100),
    platform ENUM('ios', 'android') NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    push_token VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    last_used TIMESTAMP NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_active (user_id, is_active),
    INDEX idx_token_hash (token_hash)
);

-- Security events table
CREATE TABLE IF NOT EXISTS security_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    event_type ENUM('login_success', 'login_failed', 'password_change', '2fa_enabled', '2fa_disabled', 'api_key_created', 'withdrawal_attempt', 'suspicious_activity') NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    details JSON,
    risk_score INT DEFAULT 0,
    is_resolved BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_type (user_id, event_type),
    INDEX idx_created (created_at),
    INDEX idx_risk_score (risk_score)
);

-- Fraud detection rules
CREATE TABLE IF NOT EXISTS fraud_detection_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_name VARCHAR(100) NOT NULL,
    rule_type ENUM('volume_spike', 'rapid_trades', 'unusual_ip', 'new_user_large_withdrawal', 'wash_trading', 'pump_and_dump') NOT NULL,
    conditions JSON NOT NULL,
    action ENUM('alert', 'freeze', 'block', 'require_kyc') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type_active (rule_type, is_active)
);

-- Fraud alerts table
CREATE TABLE IF NOT EXISTS fraud_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_id INT NOT NULL,
    user_id INT,
    alert_data JSON NOT NULL,
    risk_score INT NOT NULL,
    status ENUM('open', 'investigating', 'resolved', 'false_positive') DEFAULT 'open',
    assigned_to INT,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    FOREIGN KEY (rule_id) REFERENCES fraud_detection_rules(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (assigned_to) REFERENCES users(id),
    INDEX idx_status (status),
    INDEX idx_user (user_id),
    INDEX idx_created (created_at)
);

-- Add indexes to existing tables for better performance
ALTER TABLE trades ADD INDEX IF NOT EXISTS idx_created_at (created_at);
ALTER TABLE orders ADD INDEX IF NOT EXISTS idx_user_created (user_id, created_at);
ALTER TABLE deposits ADD INDEX IF NOT EXISTS idx_user_status_created (user_id, status, created_at);
ALTER TABLE withdrawals ADD INDEX IF NOT EXISTS idx_user_status_created (user_id, status, created_at);
ALTER TABLE users ADD INDEX IF NOT EXISTS idx_email_verified (email_verified);
ALTER TABLE users ADD INDEX IF NOT EXISTS idx_kyc_verified (kyc_verified);
ALTER TABLE cryptocurrencies ADD INDEX IF NOT EXISTS idx_symbol_active (symbol, is_active);
ALTER TABLE trading_pairs ADD INDEX IF NOT EXISTS idx_base_quote_active (base_currency_id, quote_currency_id, is_active);
