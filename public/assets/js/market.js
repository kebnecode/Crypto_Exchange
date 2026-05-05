// Market Data and Technical Analysis JavaScript
class MarketManager {
    constructor(app) {
        this.app = app;
        this.coinGeckoBaseURL = 'https://api.coingecko.com/api/v3';
        this.selectedCoin = null;
        this.timeframe = '1h';
        this.indicators = {};
        this.priceAlerts = [];
        this.technicalSignals = [];
        
        this.init();
    }
    
    init() {
        this.setupEventListeners();
        this.loadGlobalMarketData();
        this.loadTopCoins();
        this.loadTrendingCoins();
    }
    
    setupEventListeners() {
        // Coin search
        document.getElementById('coin-search')?.addEventListener('input', (e) => {
            this.searchCoins(e.target.value);
        });
        
        // Timeframe selection
        document.querySelectorAll('.timeframe-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.changeTimeframe(e.target.dataset.timeframe);
            });
        });
        
        // Indicator toggles
        document.querySelectorAll('.indicator-toggle').forEach(toggle => {
            toggle.addEventListener('change', (e) => {
                this.toggleIndicator(e.target.dataset.indicator, e.target.checked);
            });
        });
        
        // Price alert creation
        document.getElementById('create-alert-btn')?.addEventListener('click', () => {
            this.showPriceAlertModal();
        });
        
        // Technical analysis refresh
        document.getElementById('refresh-analysis-btn')?.addEventListener('click', () => {
            this.refreshTechnicalAnalysis();
        });
    }
    
    async loadGlobalMarketData() {
        try {
            const response = await this.app.apiRequest('/market/global');
            const data = response.data;
            
            this.updateGlobalStats(data);
        } catch (error) {
            console.error('Failed to load global market data:', error);
        }
    }
    
    updateGlobalStats(data) {
        const container = document.getElementById('global-stats');
        if (!container) return;
        
        container.innerHTML = `
            <div class="stat-item">
                <div class="stat-label">Market Cap</div>
                <div class="stat-value">$${this.formatNumber(data.total_market_cap)}</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">24h Volume</div>
                <div class="stat-value">$${this.formatNumber(data.total_volume_24h)}</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">BTC Dominance</div>
                <div class="stat-value">${data.bitcoin_dominance.toFixed(2)}%</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">Active Cryptos</div>
                <div class="stat-value">${data.active_cryptocurrencies.toLocaleString()}</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">Market Cap Change</div>
                <div class="stat-value ${data.market_cap_change_24h >= 0 ? 'positive' : 'negative'}">
                    ${data.market_cap_change_24h >= 0 ? '+' : ''}${data.market_cap_change_24h.toFixed(2)}%
                </div>
            </div>
        `;
    }
    
    async loadTopCoins(perPage = 50) {
        try {
            const response = await this.app.apiRequest(`/market/top-coins?per_page=${perPage}`);
            const coins = response.data;
            
            this.renderTopCoins(coins);
        } catch (error) {
            console.error('Failed to load top coins:', error);
        }
    }
    
    renderTopCoins(coins) {
        const container = document.getElementById('top-coins');
        if (!container) return;
        
        container.innerHTML = coins.map(coin => `
            <div class="coin-row" data-id="${coin.id}">
                <div class="coin-rank">${coin.market_cap_rank}</div>
                <div class="coin-info">
                    <img src="https://assets.coingecko.com/coins/images/coin/thumb/${coin.id}/small.png" alt="${coin.name}" class="coin-icon">
                    <div class="coin-details">
                        <div class="coin-name">${coin.name}</div>
                        <div class="coin-symbol">${coin.symbol}</div>
                    </div>
                </div>
                <div class="coin-price">$${coin.current_price.toLocaleString()}</div>
                <div class="coin-change ${coin.price_change_percentage_24h >= 0 ? 'positive' : 'negative'}">
                    ${coin.price_change_percentage_24h >= 0 ? '+' : ''}${coin.price_change_percentage_24h.toFixed(2)}%
                </div>
                <div class="coin-volume">$${this.formatNumber(coin.total_volume)}</div>
                <div class="coin-market-cap">$${this.formatNumber(coin.market_cap)}</div>
                <div class="coin-actions">
                    <button class="btn btn-small btn-primary" onclick="marketManager.selectCoin('${coin.id}')">
                        Trade
                    </button>
                    <button class="btn btn-small btn-outline" onclick="marketManager.showCoinDetails('${coin.id}')">
                        Details
                    </button>
                </div>
            </div>
        `).join('');
    }
    
    async loadTrendingCoins() {
        try {
            const response = await this.app.apiRequest('/market/trending');
            const trending = response.data;
            
            this.renderTrendingCoins(trending);
        } catch (error) {
            console.error('Failed to load trending coins:', error);
        }
    }
    
    renderTrendingCoins(trending) {
        const container = document.getElementById('trending-coins');
        if (!container) return;
        
        container.innerHTML = trending.map(coin => `
            <div class="trending-coin" data-id="${coin.id}">
                <div class="trending-rank">🔥 ${coin.market_cap_rank || 'New'}</div>
                <div class="trending-info">
                    <div class="trending-name">${coin.name}</div>
                    <div class="trending-symbol">${coin.symbol}</div>
                </div>
                <div class="trending-price">$${coin.price_btc ? coin.price_btc.toFixed(8) : 'N/A'}</div>
                <div class="trending-change ${coin.price_change_percentage >= 0 ? 'positive' : 'negative'}">
                    ${coin.price_change_percentage >= 0 ? '+' : ''}${coin.price_change_percentage.toFixed(2)}%
                </div>
                <div class="trending-score">Score: ${coin.score.toFixed(2)}</div>
            </div>
        `).join('');
    }
    
    async searchCoins(query) {
        if (query.length < 2) {
            document.getElementById('search-results')?.classList.remove('show');
            return;
        }
        
        try {
            const response = await this.app.apiRequest(`/market/search?query=${encodeURIComponent(query)}`);
            const results = response.data;
            
            this.renderSearchResults(results);
        } catch (error) {
            console.error('Failed to search coins:', error);
        }
    }
    
    renderSearchResults(results) {
        const container = document.getElementById('search-results');
        if (!container) return;
        
        if (results.length === 0) {
            container.innerHTML = '<div class="no-results">No coins found</div>';
        } else {
            container.innerHTML = results.map(coin => `
                <div class="search-result" onclick="marketManager.selectCoin('${coin.id}')">
                    <img src="${coin.thumb}" alt="${coin.name}" class="search-icon">
                    <div class="search-info">
                        <div class="search-name">${coin.name}</div>
                        <div class="search-symbol">${coin.symbol}</div>
                    </div>
                    <div class="search-rank">#${coin.market_cap_rank || 'N/A'}</div>
                </div>
            `).join('');
        }
        
        container.classList.add('show');
    }
    
    async selectCoin(coinId) {
        this.selectedCoin = coinId;
        
        // Hide search results
        document.getElementById('search-results')?.classList.remove('show');
        
        // Load coin details
        await this.loadCoinDetails(coinId);
        
        // Load technical analysis
        await this.loadTechnicalAnalysis(coinId);
        
        // Load historical data
        await this.loadHistoricalData(coinId, this.timeframe);
        
        // Update UI
        this.updateSelectedCoinUI();
    }
    
    async loadCoinDetails(coinId) {
        try {
            const response = await this.app.apiRequest(`/market/coin/${coinId}`);
            const details = response.data;
            
            this.renderCoinDetails(details);
        } catch (error) {
            console.error('Failed to load coin details:', error);
        }
    }
    
    renderCoinDetails(details) {
        const container = document.getElementById('coin-details');
        if (!container) return;
        
        container.innerHTML = `
            <div class="coin-header">
                <div class="coin-title">
                    <h2>${details.name} (${details.symbol})</h2>
                    <div class="coin-price-large">$${details.market_data.current_price.toLocaleString()}</div>
                    <div class="coin-change-large ${details.market_data.price_change_percentage_24h >= 0 ? 'positive' : 'negative'}">
                        ${details.market_data.price_change_percentage_24h >= 0 ? '+' : ''}${details.market_data.price_change_percentage_24h.toFixed(2)}%
                    </div>
                </div>
            </div>
            
            <div class="coin-stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Market Cap</div>
                    <div class="stat-value">$${this.formatNumber(details.market_data.market_cap)}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">24h Volume</div>
                    <div class="stat-value">$${this.formatNumber(details.market_data.total_volume)}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Circulating Supply</div>
                    <div class="stat-value">${this.formatNumber(details.market_data.circulating_supply)} ${details.symbol}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">All Time High</div>
                    <div class="stat-value">$${this.formatNumber(details.market_data.ath)}</div>
                    <div class="stat-label small">${details.market_data.ath_change_percentage >= 0 ? '+' : ''}${details.market_data.ath_change_percentage.toFixed(2)}%</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">All Time Low</div>
                    <div class="stat-value">$${this.formatNumber(details.market_data.atl)}</div>
                    <div class="stat-label small">${details.market_data.atl_change_percentage >= 0 ? '+' : ''}${details.market_data.atl_change_percentage.toFixed(2)}%</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">7 Day Change</div>
                    <div class="stat-value ${details.market_data.price_change_percentage_7d >= 0 ? 'positive' : 'negative'}">
                        ${details.market_data.price_change_percentage_7d >= 0 ? '+' : ''}${details.market_data.price_change_percentage_7d.toFixed(2)}%
                    </div>
                </div>
            </div>
            
            <div class="coin-description">
                <h3>About ${details.name}</h3>
                <p>${details.description}</p>
            </div>
        `;
    }
    
    async loadTechnicalAnalysis(coinId) {
        if (!this.selectedCoin) return;
        
        try {
            const response = await this.app.apiRequest(`/trading/technical-analysis/${coinId}?timeframe=${this.timeframe}`);
            const analysis = response.data;
            
            this.renderTechnicalAnalysis(analysis);
        } catch (error) {
            console.error('Failed to load technical analysis:', error);
        }
    }
    
    renderTechnicalAnalysis(analysis) {
        const container = document.getElementById('technical-analysis');
        if (!container) return;
        
        container.innerHTML = `
            <div class="analysis-header">
                <h3>Technical Analysis</h3>
                <div class="analysis-signal ${analysis.signal}">
                    ${analysis.signal.toUpperCase()} Signal
                </div>
                <div class="analysis-confidence">
                    Confidence: ${analysis.confidence}%
                </div>
            </div>
            
            <div class="indicators-grid">
                ${this.renderIndicator(analysis.indicators.rsi, 'RSI')}
                ${this.renderIndicator(analysis.indicators.macd, 'MACD')}
                ${this.renderIndicator(analysis.indicators.bollinger, 'Bollinger Bands')}
                ${this.renderIndicator(analysis.indicators.stochastic, 'Stochastic')}
            </div>
            
            <div class="recommendations">
                <h4>Trading Recommendations</h4>
                <ul>
                    ${analysis.recommendations.map(rec => `<li>${rec}</li>`).join('')}
                </ul>
            </div>
        `;
    }
    
    renderIndicator(indicator, name) {
        if (!indicator) return '';
        
        return `
            <div class="indicator-card">
                <h4>${name}</h4>
                <div class="indicator-value">${indicator.value || indicator.macd || indicator.k}</div>
                <div class="indicator-signal ${indicator.signal || indicator.signal_type}">
                    ${indicator.signal || indicator.signal_type || 'Neutral'}
                </div>
            </div>
        `;
    }
    
    async loadHistoricalData(coinId, timeframe, days = 30) {
        try {
            const response = await this.app.apiRequest(`/market/historical/${coinId}?days=${days}&vs_currency=usd`);
            const data = response.data;
            
            this.renderChart(data);
        } catch (error) {
            console.error('Failed to load historical data:', error);
        }
    }
    
    renderChart(data) {
        const canvas = document.getElementById('market-chart');
        if (!canvas) return;
        
        const ctx = canvas.getContext('2d');
        
        // Clear canvas
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        
        if (data.length === 0) return;
        
        // Prepare data
        const prices = data.map(d => d.price);
        const timestamps = data.map(d => d.timestamp);
        
        const minPrice = Math.min(...prices);
        const maxPrice = Math.max(...prices);
        const priceRange = maxPrice - minPrice;
        
        const width = canvas.width;
        const height = canvas.height;
        const padding = 40;
        const chartWidth = width - 2 * padding;
        const chartHeight = height - 2 * padding;
        
        // Draw grid
        ctx.strokeStyle = '#2a2a3e';
        ctx.lineWidth = 1;
        
        for (let i = 0; i <= 5; i++) {
            const y = padding + (chartHeight / 5) * i;
            ctx.beginPath();
            ctx.moveTo(padding, y);
            ctx.lineTo(width - padding, y);
            ctx.stroke();
        }
        
        // Draw price line
        ctx.strokeStyle = '#00d4aa';
        ctx.lineWidth = 2;
        ctx.beginPath();
        
        data.forEach((point, index) => {
            const x = padding + (chartWidth / (data.length - 1)) * index;
            const y = padding + chartHeight - ((point.price - minPrice) / priceRange) * chartHeight;
            
            if (index === 0) {
                ctx.moveTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
        });
        
        ctx.stroke();
        
        // Draw area under line
        ctx.fillStyle = 'rgba(0, 212, 170, 0.1)';
        ctx.beginPath();
        
        data.forEach((point, index) => {
            const x = padding + (chartWidth / (data.length - 1)) * index;
            const y = padding + chartHeight - ((point.price - minPrice) / priceRange) * chartHeight;
            
            if (index === 0) {
                ctx.moveTo(x, height - padding);
                ctx.lineTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
        });
        
        ctx.lineTo(width - padding, height - padding);
        ctx.closePath();
        ctx.fill();
        
        // Draw price labels
        ctx.fillStyle = '#a0a0a0';
        ctx.font = '12px Inter';
        
        for (let i = 0; i <= 5; i++) {
            const price = minPrice + (priceRange / 5) * (5 - i);
            const y = padding + (chartHeight / 5) * i;
            ctx.fillText(`$${price.toFixed(2)}`, 5, y + 4);
        }
    }
    
    async createPriceAlert(coinId, targetPrice, condition) {
        try {
            const response = await this.app.apiRequest('/market/alerts', {
                method: 'POST',
                body: JSON.stringify({
                    symbol: coinId,
                    price: targetPrice,
                    condition: condition
                })
            });
            
            this.app.showNotification('Price alert created successfully', 'success');
            this.loadPriceAlerts();
        } catch (error) {
            console.error('Failed to create price alert:', error);
        }
    }
    
    async loadPriceAlerts() {
        try {
            const response = await this.app.apiRequest('/market/alerts');
            this.priceAlerts = response.data;
            
            this.renderPriceAlerts();
        } catch (error) {
            console.error('Failed to load price alerts:', error);
        }
    }
    
    renderPriceAlerts() {
        const container = document.getElementById('price-alerts');
        if (!container) return;
        
        if (this.priceAlerts.length === 0) {
            container.innerHTML = '<div class="no-alerts">No price alerts set</div>';
            return;
        }
        
        container.innerHTML = this.priceAlerts.map(alert => `
            <div class="alert-item">
                <div class="alert-info">
                    <div class="alert-coin">${alert.symbol}</div>
                    <div class="alert-condition">
                        Alert when price goes ${alert.condition} $${alert.target_price}
                    </div>
                </div>
                <div class="alert-actions">
                    <button class="btn btn-small btn-danger" onclick="marketManager.deleteAlert(${alert.id})">
                        Delete
                    </button>
                </div>
            </div>
        `).join('');
    }
    
    async deleteAlert(alertId) {
        try {
            await this.app.apiRequest(`/market/alerts/${alertId}`, {
                method: 'DELETE'
            });
            
            this.app.showNotification('Price alert deleted', 'success');
            this.loadPriceAlerts();
        } catch (error) {
            console.error('Failed to delete price alert:', error);
        }
    }
    
    showPriceAlertModal() {
        if (!this.selectedCoin) {
            this.app.showNotification('Please select a coin first', 'error');
            return;
        }
        
        const modal = document.getElementById('price-alert-modal');
        if (modal) {
            modal.style.display = 'block';
        }
    }
    
    changeTimeframe(timeframe) {
        this.timeframe = timeframe;
        
        // Update UI
        document.querySelectorAll('.timeframe-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.timeframe === timeframe);
        });
        
        // Reload data if coin is selected
        if (this.selectedCoin) {
            this.loadTechnicalAnalysis(this.selectedCoin);
            this.loadHistoricalData(this.selectedCoin, timeframe);
        }
    }
    
    toggleIndicator(indicator, enabled) {
        if (enabled) {
            this.loadIndicator(indicator);
        } else {
            this.hideIndicator(indicator);
        }
    }
    
    async loadIndicator(indicator) {
        if (!this.selectedCoin) return;
        
        try {
            const response = await this.app.apiRequest(`/trading/indicators/${this.selectedCoin}/${indicator}?timeframe=${this.timeframe}`);
            this.indicators[indicator] = response.data;
            
            this.updateIndicatorDisplay(indicator);
        } catch (error) {
            console.error(`Failed to load ${indicator} indicator:`, error);
        }
    }
    
    updateIndicatorDisplay(indicator) {
        const container = document.getElementById(`${indicator}-display`);
        if (!container || !this.indicators[indicator]) return;
        
        const data = this.indicators[indicator];
        container.innerHTML = this.formatIndicatorData(data, indicator);
    }
    
    formatIndicatorData(data, indicator) {
        switch (indicator) {
            case 'rsi':
                return `
                    <div class="indicator-value">${data.value}</div>
                    <div class="indicator-signal ${data.signal}">${data.signal}</div>
                `;
            case 'macd':
                return `
                    <div class="macd-values">
                        <div>MACD: ${data.macd}</div>
                        <div>Signal: ${data.signal}</div>
                        <div>Histogram: ${data.histogram}</div>
                    </div>
                    <div class="indicator-signal ${data.signal_type}">${data.signal_type}</div>
                `;
            case 'bollinger':
                return `
                    <div class="bollinger-values">
                        <div>Upper: $${data.upper}</div>
                        <div>Middle: $${data.middle}</div>
                        <div>Lower: $${data.lower}</div>
                    </div>
                    <div class="indicator-signal ${data.signal}">${data.signal}</div>
                `;
            default:
                return JSON.stringify(data);
        }
    }
    
    async refreshTechnicalAnalysis() {
        if (!this.selectedCoin) return;
        
        const refreshBtn = document.getElementById('refresh-analysis-btn');
        if (refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
        }
        
        try {
            await this.loadTechnicalAnalysis(this.selectedCoin);
            this.app.showNotification('Technical analysis updated', 'success');
        } catch (error) {
            console.error('Failed to refresh technical analysis:', error);
        } finally {
            if (refreshBtn) {
                refreshBtn.disabled = false;
                refreshBtn.textContent = 'Refresh Analysis';
            }
        }
    }
    
    updateSelectedCoinUI() {
        // Update navigation
        document.querySelectorAll('.coin-row').forEach(row => {
            row.classList.toggle('selected', row.dataset.id === this.selectedCoin);
        });
        
        // Show coin details panel
        document.getElementById('coin-details-panel')?.classList.add('show');
    }
    
    formatNumber(num) {
        if (num >= 1e9) return (num / 1e9).toFixed(2) + 'B';
        if (num >= 1e6) return (num / 1e6).toFixed(2) + 'M';
        if (num >= 1e3) return (num / 1e3).toFixed(2) + 'K';
        return num.toFixed(2);
    }
    
    showCoinDetails(coinId) {
        // Navigate to coin details page or show modal
        this.selectCoin(coinId);
        document.getElementById('coin-details-panel')?.scrollIntoView({ behavior: 'smooth' });
    }
}

// Initialize market manager when page loads
let marketManager;

document.addEventListener('DOMContentLoaded', () => {
    if (typeof app !== 'undefined') {
        marketManager = new MarketManager(app);
    }
});
