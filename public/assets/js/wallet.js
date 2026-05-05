// Wallet Management JavaScript
class WalletManager {
    constructor(app) {
        this.app = app;
        this.wallets = [];
        this.transactions = [];
        this.selectedCurrency = null;
        
        this.init();
    }
    
    init() {
        this.setupEventListeners();
        this.loadWallets();
    }
    
    setupEventListeners() {
        document.addEventListener('click', (e) => {
            if (e.target.closest('.wallet-card')) {
                this.selectCurrency(e.target.closest('.wallet-card').dataset.symbol);
            }
            
            if (e.target.closest('.deposit-btn')) {
                this.showDepositModal();
            }
            
            if (e.target.closest('.withdraw-btn')) {
                this.showWithdrawModal();
            }
        });
        
        // Deposit form
        document.getElementById('deposit-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            this.processDeposit();
        });
        
        // Withdrawal form
        document.getElementById('withdrawal-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            this.processWithdrawal();
        });
    }
    
    async loadWallets() {
        try {
            const response = await this.app.apiRequest('/wallet/balances');
            this.wallets = response.data.balances;
            this.renderWallets();
        } catch (error) {
            console.error('Failed to load wallets:', error);
        }
    }
    
    renderWallets() {
        const container = document.getElementById('wallet-container');
        if (!container) return;
        
        container.innerHTML = `
            <div class="wallet-overview">
                <div class="total-balance">
                    <h3>Total Balance</h3>
                    <div class="total-amount">$${this.wallets.reduce((sum, w) => sum + (w.balance * this.getUSDPrice(w.symbol)), 0).toFixed(2)}</div>
                </div>
            </div>
            <div class="wallet-grid">
                ${this.wallets.map(wallet => this.createWalletCard(wallet)).join('')}
            </div>
        `;
        
        // Add animations
        container.querySelectorAll('.wallet-card').forEach((card, index) => {
            card.style.animationDelay = `${index * 0.1}s`;
            card.classList.add('fade-in');
        });
    }
    
    createWalletCard(wallet) {
        const usdValue = wallet.balance * this.getUSDPrice(wallet.symbol);
        const percentage = wallet.balance > 0 ? ((wallet.balance / (wallet.balance + wallet.frozen)) * 100).toFixed(1) : 100;
        
        return `
            <div class="wallet-card" data-symbol="${wallet.symbol}">
                <div class="wallet-header">
                    <div class="wallet-info">
                        <div class="wallet-symbol">${wallet.symbol}</div>
                        <div class="wallet-name">${wallet.name}</div>
                    </div>
                    <div class="wallet-balance">
                        <div class="balance-amount">${this.formatBalance(wallet.balance)}</div>
                        <div class="balance-usd">$${usdValue.toFixed(2)}</div>
                    </div>
                </div>
                
                <div class="wallet-details">
                    <div class="balance-breakdown">
                        <div class="balance-item">
                            <span class="label">Available</span>
                            <span class="value">${this.formatBalance(wallet.balance)}</span>
                        </div>
                        <div class="balance-item">
                            <span class="label">Frozen</span>
                            <span class="value">${this.formatBalance(wallet.frozen)}</span>
                        </div>
                    </div>
                    
                    <div class="balance-bar">
                        <div class="balance-fill" style="width: ${percentage}%"></div>
                    </div>
                </div>
                
                <div class="wallet-actions">
                    <button class="btn btn-small btn-primary deposit-btn">Deposit</button>
                    <button class="btn btn-small btn-secondary withdraw-btn">Withdraw</button>
                    <button class="btn btn-small btn-outline" onclick="walletManager.showTransactions('${wallet.symbol}')">History</button>
                </div>
            </div>
        `;
    }
    
    selectCurrency(symbol) {
        this.selectedCurrency = this.wallets.find(w => w.symbol === symbol);
        
        // Update UI
        document.querySelectorAll('.wallet-card').forEach(card => {
            card.classList.toggle('active', card.dataset.symbol === symbol);
        });
        
        // Load transaction history for this currency
        this.loadTransactions(symbol);
    }
    
    async loadTransactions(symbol = null) {
        try {
            const url = symbol ? `/wallet/transactions?type=${symbol}` : '/wallet/transactions';
            const response = await this.app.apiRequest(url);
            this.transactions = response.data;
            this.renderTransactions();
        } catch (error) {
            console.error('Failed to load transactions:', error);
        }
    }
    
    renderTransactions() {
        const container = document.getElementById('transaction-list');
        if (!container) return;
        
        if (this.transactions.length === 0) {
            container.innerHTML = '<div class="no-transactions">No transactions found</div>';
            return;
        }
        
        container.innerHTML = this.transactions.map(tx => this.createTransactionItem(tx)).join('');
    }
    
    createTransactionItem(transaction) {
        const isDeposit = transaction.type === 'deposit';
        const statusClass = this.getStatusClass(transaction.status);
        const statusText = this.getStatusText(transaction.status);
        
        return `
            <div class="transaction-item fade-in">
                <div class="transaction-icon ${isDeposit ? 'deposit' : 'withdrawal'}">
                    <i class="icon-${isDeposit ? 'arrow-down' : 'arrow-up'}"></i>
                </div>
                
                <div class="transaction-details">
                    <div class="transaction-header">
                        <span class="transaction-type">${isDeposit ? 'Deposit' : 'Withdrawal'}</span>
                        <span class="transaction-status ${statusClass}">${statusText}</span>
                    </div>
                    
                    <div class="transaction-info">
                        <div class="transaction-amount ${isDeposit ? 'positive' : 'negative'}">
                            ${isDeposit ? '+' : '-'}${this.formatBalance(transaction.amount)} ${transaction.symbol}
                        </div>
                        <div class="transaction-time">${this.formatTime(transaction.created_at)}</div>
                    </div>
                    
                    ${transaction.tx_hash ? `
                        <div class="transaction-hash">
                            <span class="label">Tx Hash:</span>
                            <a href="#" class="hash-link" onclick="walletManager.copyToClipboard('${transaction.tx_hash}')">
                                ${this.truncateHash(transaction.tx_hash)}
                            </a>
                        </div>
                    ` : ''}
                    
                    ${transaction.to_address ? `
                        <div class="transaction-address">
                            <span class="label">To:</span>
                            <span class="address">${this.truncateAddress(transaction.to_address)}</span>
                        </div>
                    ` : ''}
                </div>
            </div>
        `;
    }
    
    showDepositModal() {
        if (!this.selectedCurrency) {
            this.app.showNotification('Please select a currency first', 'error');
            return;
        }
        
        this.loadDepositAddress();
        
        const modal = document.getElementById('deposit-modal');
        if (modal) {
            modal.style.display = 'block';
        }
    }
    
    async loadDepositAddress() {
        try {
            const response = await this.app.apiRequest(`/wallet/deposit/${this.selectedCurrency.symbol}`);
            const address = response.data.address;
            
            const addressElement = document.getElementById('deposit-address');
            const qrElement = document.getElementById('deposit-qr');
            
            if (addressElement) {
                addressElement.textContent = address;
            }
            
            if (qrElement) {
                // Generate QR code (simplified - in production use a QR library)
                qrElement.innerHTML = `<div class="qr-placeholder">QR Code for ${address}</div>`;
            }
            
        } catch (error) {
            console.error('Failed to load deposit address:', error);
        }
    }
    
    showWithdrawModal() {
        if (!this.selectedCurrency) {
            this.app.showNotification('Please select a currency first', 'error');
            return;
        }
        
        const modal = document.getElementById('withdrawal-modal');
        if (modal) {
            modal.style.display = 'block';
            
            // Update available balance
            const balanceElement = document.getElementById('available-balance');
            if (balanceElement) {
                balanceElement.textContent = `${this.formatBalance(this.selectedCurrency.balance)} ${this.selectedCurrency.symbol}`;
            }
        }
    }
    
    async processDeposit() {
        const form = document.getElementById('deposit-form');
        const formData = new FormData(form);
        
        const depositData = {
            symbol: this.selectedCurrency.symbol,
            amount: parseFloat(formData.get('amount')),
            tx_hash: formData.get('tx_hash'),
            from_address: formData.get('from_address')
        };
        
        try {
            const response = await this.app.apiRequest('/wallet/deposit', {
                method: 'POST',
                body: JSON.stringify(depositData)
            });
            
            this.app.showNotification('Deposit submitted successfully', 'success');
            form.reset();
            this.closeModal('deposit-modal');
            this.loadTransactions();
            
        } catch (error) {
            console.error('Failed to process deposit:', error);
        }
    }
    
    async processWithdrawal() {
        const form = document.getElementById('withdrawal-form');
        const formData = new FormData(form);
        
        const withdrawalData = {
            symbol: this.selectedCurrency.symbol,
            amount: parseFloat(formData.get('amount')),
            to_address: formData.get('to_address')
        };
        
        try {
            const response = await this.app.apiRequest('/wallet/withdraw', {
                method: 'POST',
                body: JSON.stringify(withdrawalData)
            });
            
            this.app.showNotification('Withdrawal request submitted', 'success');
            form.reset();
            this.closeModal('withdrawal-modal');
            this.loadTransactions();
            
        } catch (error) {
            console.error('Failed to process withdrawal:', error);
        }
    }
    
    showTransactions(symbol) {
        const currency = this.wallets.find(w => w.symbol === symbol);
        if (currency) {
            this.selectedCurrency = currency;
            this.loadTransactions(symbol);
        }
    }
    
    copyToClipboard(text) {
        navigator.clipboard.writeText(text).then(() => {
            this.app.showNotification('Copied to clipboard', 'success');
        });
    }
    
    getUSDPrice(symbol) {
        // Simplified price mapping - in production use real-time API
        const prices = {
            'BTC': 45000,
            'ETH': 3000,
            'USDT': 1,
            'BNB': 300,
            'ADA': 0.5,
            'DOT': 20,
            'SOL': 100,
            'XRP': 0.6
        };
        return prices[symbol] || 0;
    }
    
    formatBalance(balance) {
        if (balance >= 1000) {
            return balance.toFixed(2);
        } else if (balance >= 1) {
            return balance.toFixed(4);
        } else {
            return balance.toFixed(8);
        }
    }
    
    formatTime(timestamp) {
        const date = new Date(timestamp);
        return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
    }
    
    truncateHash(hash) {
        return hash ? hash.substring(0, 8) + '...' + hash.substring(hash.length - 8) : '';
    }
    
    truncateAddress(address) {
        return address ? address.substring(0, 10) + '...' + address.substring(address.length - 10) : '';
    }
    
    getStatusClass(status) {
        const statusClasses = {
            'pending': 'warning',
            'confirmed': 'info',
            'completed': 'success',
            'failed': 'danger',
            'cancelled': 'secondary'
        };
        return statusClasses[status] || 'secondary';
    }
    
    getStatusText(status) {
        const statusTexts = {
            'pending': 'Pending',
            'confirmed': 'Confirmed',
            'completed': 'Completed',
            'failed': 'Failed',
            'cancelled': 'Cancelled'
        };
        return statusTexts[status] || status;
    }
    
    closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.style.display = 'none';
        }
    }
}

// Initialize wallet manager when page loads
let walletManager;

document.addEventListener('DOMContentLoaded', () => {
    if (typeof app !== 'undefined') {
        walletManager = new WalletManager(app);
    }
});
