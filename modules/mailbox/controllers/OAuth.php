<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Legacy OAuth entry points.
 *
 * This controller used to carry a second, near-identical copy of the OAuth
 * flow already implemented in controllers/Mailbox.php::oauth(). The two copies
 * had drifted (they handled oauth_client_id differently on disconnect), and
 * every fix had to be applied twice - the CSRF state validation added in 2.3.0
 * had to be written into both. That is exactly the kind of duplication that
 * produces a security fix landing in one path and not the other.
 *
 * The flow now lives in ONE place: Mailbox::oauth(). Nothing in the module
 * links here - the config screen points at mailbox/oauth/* throughout
 * (views/mailbox_config.php:219, 222, 318, 393, 651) - but a customer may have
 * registered this URL as the redirect URI in their Google Cloud or Entra app,
 * so the routes are preserved and forward instead of being deleted.
 */
class OAuth extends AdminController
{
    /**
     * Forward to the canonical authorize action, preserving the provider.
     *
     * @return void
     */
    public function authorize()
    {
        $provider = $this->input->get('provider');

        redirect(admin_url('mailbox/oauth/authorize'
            . (!empty($provider) ? '?provider=' . urlencode($provider) : '')));
    }

    /**
     * Forward to the canonical callback, preserving every query parameter.
     *
     * The provider appends code, state and error here; all of them must survive
     * the hop or the state comparison on the other side fails.
     *
     * @return void
     */
    public function callback()
    {
        $query = $_GET;

        redirect(admin_url('mailbox/oauth/callback'
            . (!empty($query) ? '?' . http_build_query($query) : '')));
    }

    /**
     * Disconnect is POST-only on the canonical route, and a redirect cannot
     * preserve the method or the CSRF token. Answer directly rather than
     * bouncing the caller into a GET that would be rejected.
     *
     * @return void
     */
    public function disconnect()
    {
        if ('POST' !== $this->input->method(true)) {
            show_404();
        }

        $staffId = get_staff_user_id();

        $this->db->where('staffid', $staffId);
        $this->db->update(db_prefix() . 'staff', [
            'auth_method'            => 'password',
            'oauth_provider'         => null,
            'oauth_access_token'     => null,
            'oauth_refresh_token'    => null,
            'oauth_token_expires_at' => null,
        ]);

        log_activity('OAuth account disconnected for staff: ' . $staffId . ' (legacy route)');

        if ($this->input->is_ajax_request()) {
            echo json_encode(['success' => true]);
            die;
        }

        set_alert('success', 'OAuth account disconnected');
        redirect(admin_url('mailbox/config'));
    }
}
