<?php
defined('BASEPATH') OR exit('No direct script access allowed');

use Google\Client;
use Google\Service\Drive;

class Google_login extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->config->load('google');
        $this->load->helper('url');
    }

    public function index()
    {
        $client = new Client();
        $client->setClientId($this->config->item('google_client_id'));
        $client->setClientSecret($this->config->item('google_client_secret'));
        $client->setRedirectUri(base_url('google-auth/callback'));
        $client->addScope(Drive::DRIVE);
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        redirect($client->createAuthUrl());
    }

    public function callback()
    {
        $client = new Client();
        $client->setClientId($this->config->item('google_client_id'));
        $client->setClientSecret($this->config->item('google_client_secret'));
        $client->setRedirectUri(base_url('google-auth/callback'));

        if (!isset($_GET['code'])) {
            show_error('Google auth failed');
        }

        $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

        if (isset($token['error'])) {
            show_error($token['error_description']);
        }

        file_put_contents(APPPATH . 'token.json', json_encode($token));

        echo "Google Drive connected successfully. You can close this.";
    }
}
