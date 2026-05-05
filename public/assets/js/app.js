// Crypto Exchange Frontend Application
class CryptoExchange {
    constructor() {
        this.baseURL = 'http://localhost:8000';
        this.token = localStorage.getItem('authToken');
        this.user = null;
        this.selectedPair = 'BTC/USDT';
        this.priceUpdates = {};
        this.chart = null;
        this.orderBookData = { bids: [], asks: [] };
        this.recentTrades = [];
        this.userOrders = [];
        
        this.init();
    }
    
    init() {
        this.setupEventListeners();
        this.loadTradingPairs();
        this.startRealTimeUpdates();
        
        if (this.token) {
            this.loadUserProfile();
        }
    }
    
    setupEventListeners() {
        // Navigation
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                this.navigateTo(link.dataset.page);
            });
        });
        
        // Trading pair selection
        document.addEventListener('click', (e) => {
            if (e.target.closest('.market-pair')) {
                const pair = e.target.closest('.market-pair').dataset.symbol;
                this.selectTradingPair(pair);
            }
        });
        
        // Order form
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.switchOrderTab(e.target.dataset.side);
            });
        });
        
        // Order submission
        document.getElementById('order-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            this.submitOrder();
        });
        
        // Chart timeframes
        document.querySelectorAll('.timeframe-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.changeTimeframe(e.target.dataset.timeframe);
            });
        });
    }
    
    async apiRequest(endpoint, options = {}) {
        const url = `${this.baseURL}${endpoint}`;
        const config = {
            headers: {
                'Content-Type': 'application/json',
                ...options.headers
            },
            ...options
        };
        
        if (this.token) {
            config.headers.Authorization = `Bearer ${this.token}`;
        }
        
        try {
            const response = await fetch(url, config);
            const data = await response.json();
            
            if (!response.ok) {
                throw new Error(data.error || 'Request failed');
            }
            
            return data;
        } catch (error) {
            console.error('API Error:', error);
            this.showNotification(error.message, 'error');
            throw error;
        }
    }
    
    async loadTradingPairs() {
        try {
            const response = await this.apiRequest('/trading/pairs');
            this.renderTradingPairs(response.data);
        } catch (error) {
            console.error('Failed to load trading pairs:', error);
        }
    }
    
    renderTradingPairs(pairs) {
        const container = document.getElementById('market-pairs');
        if (!container) return;
        
        container.innerHTML = pairs.map(pair => `
            <div class="market-pair fade-in" data-symbol="${pair.symbol}">
                <div class="pair-info">
                    <span class="pair-symbol">${pair.symbol}</span>
                    <span class="pair-name">${pair.base_name}/${pair.quote_name}</span>
                </div>
                <div class="pair-price">
                    <div class="price-current" data-pair="${pair.symbol}">--</div>
                    <div class="price-change" data-change="${pair.symbol}">--</div>
                </div>
            </div>
        `).join('');
        
        // Load initial prices
        pairs.forEach(pair => {
            this.loadTicker(pair.symbol);
        });
    }
    
    async loadTicker(symbol) {
        try {
            const response = await this.apiRequest(`/trading/ticker/${symbol}`);
            this.updateTicker(symbol, response.data);
        } catch (error) {
            console.error(`Failed to load ticker for ${symbol}:`, error);
        }
    }
    
    updateTicker(symbol, data) {
        const priceElement = document.querySelector(`[data-pair="${symbol}"]`);
        const changeElement = document.querySelector(`[data-change="${symbol}"]`);
        
        if (priceElement) {
            const oldPrice = parseFloat(priceElement.textContent) || 0;
            const newPrice = data.last_price;
            
            priceElement.textContent = this.formatPrice(newPrice);
            
            // Animate price change
            if (oldPrice !== 0 && oldPrice !== newPrice) {
                priceElement.classList.add(newPrice > oldPrice ? 'price-up' : 'price-down');
                setTimeout(() => {
                    priceElement.classList.remove('price-up', 'price-down');
                }, 1000);
            }
        }
        
        if (changeElement) {
            const changeClass = data.change_24h >= 0 ? 'positive' : 'negative';
            const changeSymbol = data.change_24h >= 0 ? '+' : '';
            changeElement.className = `price-change ${changeClass}`;
            changeElement.textContent = `${changeSymbol}${data.change_24h.toFixed(2)}%`;
        }
        
        this.priceUpdates[symbol] = data;
    }
    
    selectTradingPair(symbol) {
        this.selectedPair = symbol;
        
        // Update UI
        document.querySelectorAll('.market-pair').forEach(el => {
            el.classList.toggle('active', el.dataset.symbol === symbol);
        });
        
        // Load pair data
        this.loadOrderBook(symbol);
        this.loadRecentTrades(symbol);
        this.loadChart(symbol);
        this.updateSelectedPairDisplay(symbol);
    }
    
    updateSelectedPairDisplay(symbol) {
        const ticker = this.priceUpdates[symbol];
        if (!ticker) return;
        
        const display = document.getElementById('selected-pair');
        if (display) {
            display.innerHTML = `
                <h2>${symbol}</h2>
                <div class="current-price">${this.formatPrice(ticker.last_price)}</div>
                <div class="price-change ${ticker.change_24h >= 0 ? 'positive' : 'negative'}">
                    ${ticker.change_24h >= 0 ? '+' : ''}${ticker.change_24h.toFixed(2)}%
                </div>
            `;
        }
    }
    
    async loadOrderBook(symbol) {
        try {
            const response = await this.apiRequest(`/trading/orderbook/${symbol}`);
            this.orderBookData = response.data;
            this.renderOrderBook();
        } catch (error) {
            console.error('Failed to load order book:', error);
        }
    }
    
    renderOrderBook() {
        const bidsContainer = document.getElementById('order-book-bids');
        const asksContainer = document.getElementById('order-book-asks');
        
        if (bidsContainer) {
            bidsContainer.innerHTML = this.orderBookData.bids.slice(0, 10).map(bid => `
                <tr class="order-row">
                    <td class="price bid-price">${this.formatPrice(bid.price)}</td>
                    <td class="quantity">${this.formatQuantity(bid.quantity)}</td>
                    <td class="total">${this.formatPrice(bid.price * bid.quantity)}</td>
                </tr>
            `).join('');
        }
        
        if (asksContainer) {
            asksContainer.innerHTML = this.orderBookData.asks.slice(0, 10).map(ask => `
                <tr class="order-row">
                    <td class="price ask-price">${this.formatPrice(ask.price)}</td>
                    <td class="quantity">${this.formatQuantity(ask.quantity)}</td>
                    <td class="total">${this.formatPrice(ask.price * ask.quantity)}</td>
                </tr>
            `).join('');
        }
    }
    
    async loadRecentTrades(symbol) {
        try {
            const response = await this.apiRequest(`/trading/trades/${symbol}`);
            this.recentTrades = response.data;
            this.renderRecentTrades();
        } catch (error) {
            console.error('Failed to load recent trades:', error);
        }
    }
    
    renderRecentTrades() {
        const container = document.getElementById('recent-trades-list');
        if (!container) return;
        
        container.innerHTML = this.recentTrades.slice(0, 20).map(trade => `
            <div class="trade-item fade-in">
                <span class="trade-price ${trade.trade_type === 'buy' ? 'buy' : 'sell'}">
                    ${this.formatPrice(trade.price)}
                </span>
                <span class="trade-amount">${this.formatQuantity(trade.quantity)}</span>
                <span class="trade-time">${this.formatTime(trade.created_at)}</span>
            </div>
        `).join('');
    }
    
    async loadChart(symbol, timeframe = '1h') {
        try {
            const response = await this.apiRequest(`/trading/chart/${symbol}?timeframe=${timeframe}`);
            this.renderChart(response.data);
        } catch (error) {
            console.error('Failed to load chart:', error);
        }
    }
    
    renderChart(data) {
        const canvas = document.getElementById('trading-chart');
        if (!canvas) return;
        
        const ctx = canvas.getContext('2d');
        
        // Simple candlestick chart implementation
        const width = canvas.width;
        const height = canvas.height;
        const padding = 40;
        const chartWidth = width - 2 * padding;
        const chartHeight = height - 2 * padding;
        
        // Clear canvas
        ctx.clearRect(0, 0, width, height);
        
        if (data.length === 0) return;
        
        // Calculate price range
        const prices = data.flatMap(d => [d.high_price, d.low_price]);
        const minPrice = Math.min(...prices);
        const maxPrice = Math.max(...prices);
        const priceRange = maxPrice - minPrice;
        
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
        
        // Draw candlesticks
        const candleWidth = Math.max(1, chartWidth / data.length - 2);
        
        data.forEach((candle, index) => {
            const x = padding + (chartWidth / data.length) * index + candleWidth / 2;
            
            const openY = padding + chartHeight - ((candle.open_price - minPrice) / priceRange) * chartHeight;
            const closeY = padding + chartHeight - ((candle.close_price - minPrice) / priceRange) * chartHeight;
            const highY = padding + chartHeight - ((candle.high_price - minPrice) / priceRange) * chartHeight;
            const lowY = padding + chartHeight - ((candle.low_price - minPrice) / priceRange) * chartHeight;
            
            const isGreen = candle.close_price >= candle.open_price;
            ctx.strokeStyle = isGreen ? '#00ff88' : '#ff4757';
            ctx.fillStyle = isGreen ? '#00ff88' : '#ff4757';
            
            // Draw wick
            ctx.beginPath();
            ctx.moveTo(x, highY);
            ctx.lineTo(x, lowY);
            ctx.stroke();
            
            // Draw body
            const bodyTop = Math.min(openY, closeY);
            const bodyHeight = Math.abs(closeY - openY);
            
            if (bodyHeight > 1) {
                ctx.fillRect(x - candleWidth / 2, bodyTop, candleWidth, bodyHeight);
            } else {
                ctx.fillRect(x - candleWidth / 2, bodyTop, candleWidth, 1);
            }
        });
    }
    
    switchOrderTab(side) {
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.side === side);
        });
        
        const form = document.getElementById('order-form');
        if (form) {
            form.dataset.side = side;
            
            // Update button colors
            const submitBtn = form.querySelector('.btn-primary');
            submitBtn.className = `btn btn-block ${side === 'buy' ? 'btn-success' : 'btn-danger'}`;
            submitBtn.textContent = side === 'buy' ? 'Buy' : 'Sell';
        }
    }
    
    async submitOrder() {
        if (!this.token) {
            this.showNotification('Please login to place orders', 'error');
            return;
        }
        
        const form = document.getElementById('order-form');
        const formData = new FormData(form);
        
        const orderData = {
            symbol: this.selectedPair,
            type: formData.get('type') || 'limit',
            side: form.dataset.side || 'buy',
            quantity: parseFloat(formData.get('quantity')),
            price: parseFloat(formData.get('price')) || null
        };
        
        if (orderData.type === 'limit' && !orderData.price) {
            this.showNotification('Price is required for limit orders', 'error');
            return;
        }
        
        try {
            const response = await this.apiRequest('/trading/orders', {
                method: 'POST',
                body: JSON.stringify(orderData)
            });
            
            this.showNotification('Order placed successfully', 'success');
            form.reset();
            
            // Reload user orders
            this.loadUserOrders();
            
        } catch (error) {
            console.error('Failed to place order:', error);
        }
    }
    
    async loadUserOrders() {
        if (!this.token) return;
        
        try {
            const response = await this.apiRequest('/trading/orders/open');
            this.userOrders = response.data;
            this.renderUserOrders();
        } catch (error) {
            console.error('Failed to load user orders:', error);
        }
    }
    
    renderUserOrders() {
        const container = document.getElementById('user-orders');
        if (!container) return;
        
        container.innerHTML = this.userOrders.map(order => `
            <div class="order-item fade-in">
                <div class="order-info">
                    <span class="order-pair">${order.pair_symbol}</span>
                    <span class="order-side ${order.side}">${order.side.toUpperCase()}</span>
                    <span class="order-type">${order.type}</span>
                </div>
                <div class="order-details">
                    <div>Quantity: ${this.formatQuantity(order.quantity)}</div>
                    <div>Price: ${order.price ? this.formatPrice(order.price) : 'Market'}</div>
                    <div>Filled: ${this.formatQuantity(order.filled_quantity)}</div>
                </div>
                <button class="btn btn-small btn-danger" onclick="app.cancelOrder(${order.id})">
                    Cancel
                </button>
            </div>
        `).join('');
    }
    
    async cancelOrder(orderId) {
        try {
            await this.apiRequest(`/trading/orders/${orderId}`, {
                method: 'DELETE'
            });
            
            this.showNotification('Order cancelled successfully', 'success');
            this.loadUserOrders();
            
        } catch (error) {
            console.error('Failed to cancel order:', error);
        }
    }
    
    changeTimeframe(timeframe) {
        document.querySelectorAll('.timeframe-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.timeframe === timeframe);
        });
        
        this.loadChart(this.selectedPair, timeframe);
    }
    
    startRealTimeUpdates() {
        // Update prices every 5 seconds
        setInterval(() => {
            Object.keys(this.priceUpdates).forEach(symbol => {
                this.loadTicker(symbol);
            });
        }, 5000);
        
        // Update order book every 3 seconds
        setInterval(() => {
            if (this.selectedPair) {
                this.loadOrderBook(this.selectedPair);
            }
        }, 3000);
        
        // Update recent trades every 2 seconds
        setInterval(() => {
            if (this.selectedPair) {
                this.loadRecentTrades(this.selectedPair);
            }
        }, 2000);
    }
    
    formatPrice(price) {
        if (price >= 1) {
            return price.toFixed(2);
        } else if (price >= 0.01) {
            return price.toFixed(4);
        } else {
            return price.toFixed(8);
        }
    }
    
    formatQuantity(quantity) {
        if (quantity >= 1000) {
            return quantity.toFixed(0);
        } else if (quantity >= 1) {
            return quantity.toFixed(4);
        } else {
            return quantity.toFixed(8);
        }
    }
    
    formatTime(timestamp) {
        const date = new Date(timestamp);
        return date.toLocaleTimeString();
    }
    
    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        notification.textContent = message;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            notification.remove();
        }, 5000);
    }
    
    navigateTo(page) {
        // Simple navigation - in a real app, this would use a router
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.toggle('active', link.dataset.page === page);
        });
        
        // Load page content
        this.loadPage(page);
    }
    
    async loadPage(page) {
        const mainContent = document.querySelector('.main-content');
        if (!mainContent) return;
        
        switch (page) {
            case 'trading':
                mainContent.innerHTML = this.getTradingPageHTML();
                this.selectTradingPair(this.selectedPair);
                break;
            case 'wallet':
                await this.loadWalletPage();
                break;
            case 'orders':
                await this.loadOrdersPage();
                break;
            case 'profile':
                await this.loadProfilePage();
                break;
            default:
                mainContent.innerHTML = this.getTradingPageHTML();
                this.selectTradingPair(this.selectedPair);
        }
    }
    
    getTradingPageHTML() {
        return `
            <div class="trading-container">
                <div class="trading-section market-overview">
                    <h3>Markets</h3>
                    <div id="market-pairs">
                        <div class="spinner"></div>
                    </div>
                </div>
                
                <div class="trading-section">
                    <div class="chart-container">
                        <div class="chart-controls">
                            <button class="timeframe-btn active" data-timeframe="1m">1m</button>
                            <button class="timeframe-btn" data-timeframe="5m">5m</button>
                            <button class="timeframe-btn" data-timeframe="15m">15m</button>
                            <button class="timeframe-btn" data-timeframe="1h">1h</button>
                            <button class="timeframe-btn" data-timeframe="1d">1d</button>
                        </div>
                        <canvas id="trading-chart"></canvas>
                    </div>
                    
                    <div class="order-book">
                        <div class="order-book-header">Order Book</div>
                        <div class="order-book-content">
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                                <div>
                                    <h4>Bids</h4>
                                    <table class="order-book-table" id="order-book-bids">
                                        <tr><th>Price</th><th>Quantity</th><th>Total</th></tr>
                                    </table>
                                </div>
                                <div>
                                    <h4>Asks</h4>
                                    <table class="order-book-table" id="order-book-asks">
                                        <tr><th>Price</th><th>Quantity</th><th>Total</th></tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="trading-section">
                    <div class="order-form">
                        <div id="selected-pair">
                            <h2>Select a trading pair</h2>
                        </div>
                        
                        <div class="order-tabs">
                            <button class="tab-btn buy active" data-side="buy">Buy</button>
                            <button class="tab-btn sell" data-side="sell">Sell</button>
                        </div>
                        
                        <form id="order-form" data-side="buy">
                            <div class="form-group">
                                <label class="form-label">Order Type</label>
                                <select class="form-input" name="type">
                                    <option value="limit">Limit</option>
                                    <option value="market">Market</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Quantity</label>
                                <input type="number" class="form-input" name="quantity" step="0.00000001" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Price</label>
                                <input type="number" class="form-input" name="price" step="0.01">
                            </div>
                            
                            <button type="submit" class="btn btn-block btn-success">Buy</button>
                        </form>
                    </div>
                    
                    <div class="recent-trades">
                        <h4>Recent Trades</h4>
                        <div class="trades-list" id="recent-trades-list">
                            <div class="spinner"></div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
}

// Initialize the application
const app = new CryptoExchange();
