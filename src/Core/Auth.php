<?php
namespace CryptoExchange\Core;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use CryptoExchange\Models\User;

class Auth {
    private static $user = null;
    
    public static function login($email, $password) {
        $user = User::findByEmail($email);
        
        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::recordFailedLogin($email);
            return false;
        }
        
        if ($user['status'] !== 'active') {
            return false;
        }
        
        if ($user['login_attempts'] >= Config::get('security.max_login_attempts')) {
            if (strtotime($user['locked_until']) > time()) {
                return false;
            }
        }
        
        self::resetLoginAttempts($user['id']);
        self::updateLastLogin($user['id']);
        
        $token = self::generateToken($user);
        
        self::setUser($user);
        
        return [
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'role' => $user['role'],
                'kyc_verified' => $user['kyc_verified'],
                'two_factor_enabled' => $user['two_factor_enabled']
            ]
        ];
    }
    
    public static function register($username, $email, $password, $referralCode = null) {
        if (User::findByEmail($email)) {
            throw new \Exception('Email already exists');
        }
        
        if (User::findByUsername($username)) {
            throw new \Exception('Username already exists');
        }
        
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $referralCodeGenerated = self::generateReferralCode();
        $referredBy = null;
        
        if ($referralCode) {
            $referrer = User::findByReferralCode($referralCode);
            if ($referrer) {
                $referredBy = $referrer['id'];
            }
        }
        
        $userId = User::create([
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'referral_code' => $referralCodeGenerated,
            'referred_by' => $referredBy
        ]);
        
        if ($referredBy) {
            self::processReferralReward($referredBy, $userId);
        }
        
        $user = User::find($userId);
        $token = self::generateToken($user);
        
        return [
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'role' => $user['role'],
                'kyc_verified' => $user['kyc_verified'],
                'two_factor_enabled' => $user['two_factor_enabled']
            ]
        ];
    }
    
    public static function generateToken($user) {
        $payload = [
            'user_id' => $user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'iat' => time(),
            'exp' => time() + Config::get('security.jwt_expiration')
        ];
        
        return JWT::encode($payload, Config::get('security.jwt_secret'), 'HS256');
    }
    
    public static function validateToken($token) {
        try {
            $decoded = JWT::decode($token, new Key(Config::get('security.jwt_secret'), 'HS256'));
            return (array) $decoded;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public static function authenticate() {
        $headers = getallheaders();
        $token = null;
        
        if (isset($headers['Authorization'])) {
            $authHeader = $headers['Authorization'];
            $token = str_replace('Bearer ', '', $authHeader);
        } elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $token = str_replace('Bearer ', '', $_SERVER['HTTP_AUTHORIZATION']);
        }
        
        if (!$token) {
            return false;
        }
        
        $payload = self::validateToken($token);
        if (!$payload) {
            return false;
        }
        
        $user = User::find($payload['user_id']);
        if (!$user || $user['status'] !== 'active') {
            return false;
        }
        
        self::setUser($user);
        return $user;
    }
    
    public static function user() {
        return self::$user;
    }
    
    public static function setUser($user) {
        self::$user = $user;
    }
    
    public static function isLoggedIn() {
        return self::$user !== null;
    }
    
    public static function requireAuth() {
        if (!self::authenticate()) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized']);
            exit;
        }
    }
    
    public static function requireRole($role) {
        self::requireAuth();
        
        if (self::$user['role'] !== $role && self::$user['role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden']);
            exit;
        }
    }
    
    private static function recordFailedLogin($email) {
        $db = Database::getInstance();
        $user = User::findByEmail($email);
        
        if ($user) {
            $attempts = $user['login_attempts'] + 1;
            $maxAttempts = Config::get('security.max_login_attempts');
            $lockoutDuration = Config::get('security.lockout_duration');
            
            $updateData = ['login_attempts' => $attempts];
            
            if ($attempts >= $maxAttempts) {
                $updateData['locked_until'] = date('Y-m-d H:i:s', time() + $lockoutDuration);
            }
            
            $db->update('users', $updateData, 'id = ?', [$user['id']]);
        }
    }
    
    private static function resetLoginAttempts($userId) {
        $db = Database::getInstance();
        $db->update('users', [
            'login_attempts' => 0,
            'locked_until' => null
        ], 'id = ?', [$userId]);
    }
    
    private static function updateLastLogin($userId) {
        $db = Database::getInstance();
        $db->update('users', [
            'last_login' => date('Y-m-d H:i:s')
        ], 'id = ?', [$userId]);
    }
    
    private static function generateReferralCode() {
        do {
            $code = strtoupper(substr(md5(uniqid()), 0, 8));
        } while (User::findByReferralCode($code));
        
        return $code;
    }
    
    private static function processReferralReward($referrerId, $referredUserId) {
        $db = Database::getInstance();
        
        $db->insert('referral_rewards', [
            'referrer_id' => $referrerId,
            'referred_user_id' => $referredUserId,
            'reward_type' => 'signup',
            'status' => 'pending'
        ]);
    }
    
    public static function logout() {
        self::$user = null;
    }
}
