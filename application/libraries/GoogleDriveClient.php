<?php
defined('BASEPATH') OR exit('No direct script access allowed');

use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;

class GoogleDriveClient
{
    protected $client;
    protected $service;
    protected $folderId;
    protected $ci; 

   public function __construct()
    {
        // Get CI instance
        $this->ci = &get_instance();

        // Now load config using $this->ci->config
        $this->ci->config->load('google');

        $tokenPath = APPPATH . 'token.json';

        if (!file_exists($tokenPath)) {
            throw new Exception('Google OAuth token not found. Please authenticate first.');
        }

        $this->client = new \Google\Client();

        // Use actual config values now
        $this->client->setClientId($this->ci->config->item('google_client_id'));
        $this->client->setClientSecret($this->ci->config->item('google_client_secret'));
        $this->client->setRedirectUri($this->ci->config->item('google_redirect_uri'));
        $this->client->addScope(\Google\Service\Drive::DRIVE);
        $this->client->setAccessType('offline');

        // Load token
        $token = json_decode(file_get_contents($tokenPath), true);
        $this->client->setAccessToken($token);

        // Auto refresh token
        if ($this->client->isAccessTokenExpired()) {
            if ($this->client->getRefreshToken()) {
                $this->client->fetchAccessTokenWithRefreshToken(
                    $this->client->getRefreshToken()
                );
                file_put_contents($tokenPath, json_encode($this->client->getAccessToken()));
            } else {
                throw new Exception('Refresh token missing. Re-auth required.');
            }
        }

        $this->service = new \Google\Service\Drive($this->client);

        $this->folderId = '1xblzQCjOS2u229o1hr-tZWb0HXCahcc-';
    }



    public function uploadFile($filePath, $fileName, $mimeType = 'application/pdf')
    {
        $file = new DriveFile([
            'name' => $fileName,
            'parents' => [$this->folderId]
        ]);

        $content = file_get_contents($filePath);

        return $this->service->files->create($file, [
            'data' => $content,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id, webViewLink'
        ]);
    }
}
