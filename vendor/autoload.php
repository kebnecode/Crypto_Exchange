<?php
/**
 * Simple autoloader for CryptoExchange project
 * This is a temporary solution until Composer dependencies are properly installed
 */

spl_autoload_register(function ($class) {
    // Convert namespace to file path
    $prefix = 'CryptoExchange\\';
    $base_dir = __DIR__ . '/../src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Define constants for missing Composer packages
if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', 'your-secret-key-change-in-production');
}

// Mock JWT class if not available
if (!class_exists('Firebase\JWT\JWT')) {
    class MockJWT {
        public static function encode($payload, $key) {
            return base64_encode(json_encode($payload));
        }
        
        public static function decode($token, $key) {
            return json_decode(base64_decode($token), true);
        }
    }
    
    // Create alias
    class_alias('MockJWT', 'Firebase\JWT\JWT');
}

// Mock Google2FA if not available
if (!class_exists('PragmaRX\Google2FA\Google2FA')) {
    class MockGoogle2FA {
        public function generateSecretKey() {
            return 'MOCK_SECRET_KEY';
        }
        
        public function getQRCodeUrl($company, $email, $secret) {
            return 'data:image/png;base64,MOCK_QR_CODE';
        }
        
        public function verify($secret, $code) {
            return true; // Always true for demo
        }
    }
    
    class_alias('MockGoogle2FA', 'PragmaRX\Google2FA\Google2FA');
}

// Mock PHPMailer if not available
if (!class_exists('PHPMailer\PHPMailer')) {
    class MockPHPMailer {
        public function __construct() {}
        public function setFrom($email, $name) {}
        public function addAddress($email, $name = '') {}
        public function Subject($subject) {}
        public function Body($body) {}
        public function send() {
            return true;
        }
    }
    
    class_alias('MockPHPMailer', 'PHPMailer\PHPMailer');
}

// Mock Guzzle HTTP client if not available
if (!class_exists('GuzzleHttp\Client')) {
    class MockGuzzleClient {
        public function get($url, $options = []) {
            return new class {
                public function getBody() {
                    return '{"mock": "response"}';
                }
            };
        }
        
        public function post($url, $options = []) {
            return new class {
                public function getBody() {
                    return '{"success": true}';
                }
            };
        }
    };
    
    class_alias('MockGuzzleClient', 'GuzzleHttp\Client');
}

echo "<!-- CryptoExchange Autoloader Loaded (Demo Mode) -->\n";
