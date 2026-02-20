<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Cors {

    public function enable() {

        $allowed_origins = [
            'http://localhost:8080',
            'http://localhost:3000',
            'https://dcmfdcsford.in',
            'https://app.dcmfdcsford.in',
        ];

        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if (in_array($origin, $allowed_origins, true)) {
            header("Access-Control-Allow-Origin: $origin");
            header("Vary: Origin");
        }

        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Origin, Content-Type, Authorization, X-Requested-With, Accept");
        header("Access-Control-Allow-Credentials: true");

        // Handle OPTIONS preflight first
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        // Device and route check
        $ua  = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        $is_mobile =
            (strpos($ua, 'iPhone') !== false) ||
            (strpos($ua, 'Android') !== false && strpos($ua, 'Mobile') !== false);

        $mobile_allowed_routes = [
            '/transport-login',
             '/login',
            '/transport-orders',
               '/transports', 
            '/transport/delivery',
            '/firework/login',
            '/firework/transports',
            '/profile',               
        ];

        $is_transport_route = false;
        foreach ($mobile_allowed_routes as $route) {
            if (strpos($uri, $route) === 0) {
                $is_transport_route = true;
                break;
            }
        }

        if ($is_mobile && !$is_transport_route) {
            http_response_code(403);
            echo json_encode([
                'error' => 'Access denied. Mobile devices are not allowed.'
            ]);
            exit;
        }
    }
}
