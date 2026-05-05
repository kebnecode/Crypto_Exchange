<?php
namespace CryptoExchange\Controllers;

use CryptoExchange\Core\Auth;
use CryptoExchange\Core\Auth as AuthCore;

class AuthController {
    public function login() {
        header('Content-Type: application/json');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['email']) || !isset($input['password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Email and password are required']);
            return;
        }
        
        try {
            $result = AuthCore::login($input['email'], $input['password']);
            
            if ($result) {
                echo json_encode([
                    'success' => true,
                    'data' => $result
                ]);
            } else {
                http_response_code(401);
                echo json_encode(['error' => 'Invalid credentials']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Login failed: ' . $e->getMessage()]);
        }
    }
    
    public function register() {
        header('Content-Type: application/json');
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        $required = ['username', 'email', 'password'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                http_response_code(400);
                echo json_encode(['error' => ucfirst($field) . ' is required']);
                return;
            }
        }
        
        if (strlen($input['password']) < 8) {
            http_response_code(400);
            echo json_encode(['error' => 'Password must be at least 8 characters']);
            return;
        }
        
        if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email format']);
            return;
        }
        
        try {
            $result = AuthCore::register(
                $input['username'],
                $input['email'],
                $input['password'],
                $input['referral_code'] ?? null
            );
            
            echo json_encode([
                'success' => true,
                'data' => $result
            ]);
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function profile() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $user = Auth::user();
        
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'email' => $user['email'],
                'role' => $user['role'],
                'kyc_verified' => $user['kyc_verified'],
                'two_factor_enabled' => $user['two_factor_enabled'],
                'email_verified' => $user['email_verified'],
                'created_at' => $user['created_at'],
                'last_login' => $user['last_login']
            ]
        ]);
    }
    
    public function updateProfile() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        try {
            $userId = Auth::user()['id'];
            $success = \CryptoExchange\Models\User::updateProfile($userId, $input);
            
            if ($success) {
                echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'No valid fields to update']);
            }
        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function changePassword() {
        header('Content-Type: application/json');
        
        Auth::requireAuth();
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['old_password']) || !isset($input['new_password'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Old password and new password are required']);
            return;
        }
        
        if (strlen($input['new_password']) < 8) {
            http_response_code(400);
            echo json_encode(['error' => 'New password must be at least 8 characters']);
            return;
        }
        
        try {
            $userId = Auth::user()['id'];
            $success = \CryptoExchange\Models\User::changePassword(
                $userId,
                $input['old_password'],
                $input['new_password']
            );
            
            if ($success) {
                echo json_encode(['success' => true, 'message' => 'Password changed successfully']);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid old password']);
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Password change failed: ' . $e->getMessage()]);
        }
    }
    
    public function logout() {
        header('Content-Type: application/json');
        
        Auth::logout();
        
        echo json_encode([
            'success' => true,
            'message' => 'Logged out successfully'
        ]);
    }
}
