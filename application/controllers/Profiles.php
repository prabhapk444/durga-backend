<?php
defined("BASEPATH") or exit("no driect script access allowed");


class Profiles extends CI_Controller{
    public function __construct(){
        parent::__construct();
          $this->load->model(['Jwt_model','User_model']);
          $this->load->helper('response');
    header('Content-Type: application/json');
    }

   
   public function update(){
    $token = $this->Jwt_model->get_token_from_header();

    if(!$token){
        return send_error("Unauthorized", 401);
    }

    $decoded = $this->Jwt_model->decode($token);

    if (!$decoded) {
        echo json_encode(['status' => false, 'message' => 'Invalid or expired token']);
        return;
    }

    $userId = $decoded->uid ?? null;

    if(!$userId){
        echo json_encode(['status' => false, 'message' => 'Invalid token payload']);
        return;
    }

    $input = json_decode(trim(file_get_contents('php://input')), true);

    if(empty($input['name']) || empty($input['email'])){
        echo json_encode(['status' =>false ,'message' => 'Name and Email are required']);
        return;
    }

    $updateData = [
        'username' => $input['name'],
        'email' => $input['email'],
        'phone' => $input['phone'] ?? null,
    ];

    if(!empty($input['password'])){
        $updateData['password'] = password_hash($input['password'], PASSWORD_DEFAULT);
    }

    $updated = $this->User_model->update_user($updateData, $userId);

    if($updated){
        echo json_encode(['status' => true,'message' => 'Profile Updated Successfully']);
    } else {
        echo json_encode(['status' => false, 'message' => "Update failed"]);
    }
}


}