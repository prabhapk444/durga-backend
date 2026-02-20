<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Auth extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(['User_model','Jwt_model']);
        $this->load->helper('response');
    }
       
 
   public function login() {
    $input = json_decode($this->input->raw_input_stream, true);

    if (empty($input['email']) || empty($input['password'])) {
        return send_error("Email and password required", 400);
    }

    $email = $input['email'];
    $password = $input['password'];

    $result = $this->User_model->check_credentials($email, $password);

    if ($result === "EMAIL_NOT_FOUND") {
        return send_error("User not found", 404);
    }

    if ($result === "INVALID_PASSWORD") {
        return send_error("Incorrect password", 401);
    }

 
    $user = $result;

  
$payload = [
    'uid'        => $user->id,
    'role'       => $user->role,
    'email'      => $user->email,
    'username'   => $user->username,
    'factory_id' => $user->factory_id ?? null
];



    $token = $this->Jwt_model->encode($payload);

   $response = [
    'id'         => $user->id,
    'username'   => $user->username,
    'email'      => $user->email,
    'phone'      => $user->phone,
    'role'       => $user->role,
    'factory_id' => $user->factory_id,
    'token'      => $token
];


    return send_success($response, "Login successful");
}


     public function reset_password(){
      $input = json_decode(file_get_contents("php://input"),true);

    if(empty($input['email']) || empty($input['newPassword'])){
        return send_error("email and password is required",400);
    }


    $email =  $input['email'];
    $newPassword =  $input['newPassword'];


    if(strlen($newPassword) < 6){
         return send_error("password is must be atleast 6 characters",400);
    }

    $user = $this->User_model->get_by_email($email);
    if(!$user){
        return send_error("User Not Found",400);
    }

    if (password_verify($newPassword, $user->password)) {
    return send_error("New password cannot be same as the old password", 400);
}

    $hashedPassword = password_hash($newPassword,PASSWORD_DEFAULT);

    $update =  $this->User_model->update_user(['password' => $hashedPassword], $user->id);
      
    if ($update) {
            return send_success(null, "Password has been reset successfully");
        } else {
            return send_error("Failed to update password", 500);
        }


    }

}
