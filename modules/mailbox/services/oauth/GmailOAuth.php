<?php

namespace modules\mailbox\services\oauth;

defined('BASEPATH') or exit('No direct script access allowed');

use Exception;

/**
 * Gmail OAuth2 Provider
 */
class GmailOAuth
{
    private $clientId;
    private $clientSecret;
    private $redirectUri;
    
    public function __construct($clientId = null, $clientSecret = null)
    {
        // Diagnostic logging (Debug Mode only) - never log any part of the
        // client secret or write credentials to disk.
        if (function_exists('mailbox_is_debug_enabled') && mailbox_is_debug_enabled()) {
            log_activity('[MAILBOX OAUTH] GmailOAuth received - Client ID: ' . ($clientId ? 'PROVIDED' : 'EMPTY') . ', Secret: ' . ($clientSecret ? 'PROVIDED' : 'EMPTY'));
        }

        // Use provided credentials (per-staff) or fall back to global settings
        $this->clientId = $clientId ?: get_option('mailbox_gmail_client_id');
        $this->clientSecret = $clientSecret ?: get_option('mailbox_gmail_client_secret');
        $this->redirectUri = admin_url('mailbox/oauth/callback?provider=gmail');

        if (function_exists('mailbox_is_debug_enabled') && mailbox_is_debug_enabled()) {
            log_activity('[MAILBOX OAUTH] GmailOAuth after fallback - Client ID: ' . ($this->clientId ? 'SET' : 'EMPTY') . ', Secret: ' . ($this->clientSecret ? 'SET' : 'EMPTY'));
        }
    }
    
    /**
     * Get authorization URL
     *
     * @return string
     */
    public function getAuthUrl($state = null)
    {
        if (function_exists('mailbox_is_debug_enabled') && mailbox_is_debug_enabled()) {
            log_activity('[MAILBOX OAUTH] getAuthUrl() - Client ID configured: ' . ($this->clientId ? 'YES (length: ' . strlen($this->clientId) . ')' : 'NO'));
        }

        if (empty($this->clientId)) {
            log_activity('[MAILBOX OAUTH] ERROR: Client ID is empty in getAuthUrl()!');
            throw new Exception('Gmail Client ID not configured');
        }

        $params = [
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'https://mail.google.com/',
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent'
        ];

        // No state was sent at all before, leaving the account-link step open to
        // OAuth login CSRF / code injection. The caller stores it in the session
        // and compares it on callback.
        if (!empty($state)) {
            $params['state'] = $state;
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }
    
    /**
     * Exchange authorization code for access token
     *
     * @param string $code
     * @return array
     * @throws Exception
     */
    public function getAccessToken($code)
    {
        if (empty($this->clientId) || empty($this->clientSecret)) {
            throw new Exception('Gmail OAuth credentials not configured');
        }
        
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code'
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        
        $response = json_decode(curl_exec($ch), true);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if (!empty($error)) {
            throw new Exception('CURL error: ' . $error);
        }
        
        if ($httpCode !== 200 || isset($response['error'])) {
            throw new Exception('OAuth token error: ' . ($response['error_description'] ?? $response['error'] ?? 'Unknown error'));
        }
        
        return $response;
    }
    
    /**
     * Refresh access token
     *
     * @param string $refreshToken
     * @return array
     * @throws Exception
     */
    public function refreshToken($refreshToken)
    {
        if (empty($this->clientId) || empty($this->clientSecret)) {
            throw new Exception('Gmail OAuth credentials not configured');
        }
        
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token'
        ]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        
        $response = json_decode(curl_exec($ch), true);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if (!empty($error)) {
            throw new Exception('CURL error: ' . $error);
        }
        
        if ($httpCode !== 200 || isset($response['error'])) {
            throw new Exception('OAuth refresh error: ' . ($response['error_description'] ?? $response['error'] ?? 'Unknown error'));
        }
        
        return $response;
    }
}
