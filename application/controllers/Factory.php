<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Factory extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model('Factory_model');
        $this->load->model('Jwt_model');
        header('Content-Type: application/json');
    }


    private function auth_view_permission() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || !in_array($user->role, [1, 2])) {
            forbidden("Not allowed");
        }

        return $user;
    }

  
    private function auth_add_permission() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || $user->role != 1) {
            forbidden("Only admin can add factory");
        }

        return $user;
    }

   
    public function index() {
        $this->auth_view_permission(); 

        $data = $this->Factory_model->get_all();
        echo json_encode([ "status" => true, "data" => $data ]);
    }

    
    public function create() {
        $this->auth_add_permission();

        $input = json_decode(trim(file_get_contents("php://input")), true);

        if (!isset($input['name']) || empty($input['name'])) {
            echo json_encode([ "status" => false, "message" => "Factory name is required" ]);
            return;
        }

        $saved = $this->Factory_model->insert_factory($input['name']);

        echo json_encode([
            "status" => $saved,
            "message" => $saved ? "Factory Added Successfully" : "Failed to add factory"
        ]);
    }
}
