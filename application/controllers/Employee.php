<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Employee extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(["User_model", "Jwt_model","Dashboard_model"]);
        $this->load->helper("response");
    }

    private function authenticate() {
        $token = $this->Jwt_model->get_token_from_header();
        if (!$token) {
            send_error("Unauthorized: No token provided", 401);
            return null;
        }

        $decoded = $this->Jwt_model->verify_token($token);
        if (!$decoded) {
            send_error("Invalid or expired token", 401);
            return null;
        }

        $decoded = (is_array($decoded)) ? (object)$decoded : $decoded;

        if (empty($decoded->uid)) {
            send_error("Invalid token payload: UID missing", 401);
            return null;
        }

        $user = $this->User_model->get_by_id($decoded->uid);
        if (!$user) {
            send_error("User not found", 401);
            return null;
        }

        $user->role = (int)$user->role;

        return $user;
    }

    public function index() {
        $user = $this->authenticate();
        if (!$user) return;

        if (!in_array($user->role, [1, 2])) {
            return send_error("Permission denied", 403);
        }

        $this->db->where_in("role", [2, 3, 4]);
         $employees = $this->User_model->get_employees_with_factory();

        echo json_encode($employees);
    }

     public function create() {
        $user = $this->authenticate();
        if (!$user) return;

        if ($user->role !== 1) {
            return send_error("Permission denied", 403);
        }

        $input = json_decode(file_get_contents("php://input"), true);
        if (!$input) {
            return send_error("Invalid input data", 400);
        }

        


        $insert = [
            "username"   => $input["name"] ?? '',
            "email"      => $input["email"] ?? '',
            "phone"      => $input["phone"] ?? '',
            "role"       => isset($input["role"]) ? (int)$input["role"] : 0,
            "factory_id" => $input["factory_id"],
            "password"   => isset($input["password"]) ? password_hash($input["password"], PASSWORD_DEFAULT) : '',
            "created_by" => $user->id,
            "created_at" => date('Y-m-d H:i:s')
        ];

        $this->User_model->insert($insert);

        echo json_encode(["success" => "Employee Added"]);
    }

    public function update($id = null) {
        if (!$id) {
            return send_error("Missing employee ID", 400);
        }

        $user = $this->authenticate();
        if (!$user) return;

        if ($user->role !== 1) {
            return send_error("Permission denied", 403);
        }

        $input = json_decode(file_get_contents("php://input"), true);
        if (!$input) {
            return send_error("Invalid input data", 400);
        }

      

        $update = [
            "username"   => $input["name"] ?? '',
            "email"      => $input["email"] ?? '',
            "phone"      => $input["phone"] ?? '',
            "factory_id" => $input["factory_id"],
            "role"       => isset($input["role"]) ? (int)$input["role"] : 0,
            "updated_by" => $user->id,
            "updated_at" => date('Y-m-d H:i:s')
        ];

        if (!empty($input["password"])) {
            $update["password"] = password_hash($input["password"], PASSWORD_DEFAULT);
        }

        $this->User_model->update_employee($id, $update);

        echo json_encode(["success" => "Employee Updated"]);
    }



    public function delete($id = null) {
        if (!$id) {
            return send_error("Missing employee ID", 400);
        }

        $user = $this->authenticate();
        if (!$user) return;

        if ($user->role !== 1) {
            return send_error("Permission denied", 403);
        }

        $this->User_model->delete_employee($id);

        echo json_encode(["success" => "Employee Deleted"]);
    }

    public function stats() {
        $user = $this->authenticate();
        if (!$user) return;

        if ((int)$user->role !== 3) {
            return send_error("Permission denied: Only employees allowed", 403);
        }

        $email = $user->email;

        if (!$email) {
            return $this->output
                        ->set_status_header(400)
                        ->set_output(json_encode(['error' => 'email missing in token']));
        }

     
         $data = $this->Dashboard_model->get_employee_order_stats($email);


        $this->output->set_content_type('application/json')->set_output(json_encode([
            'success' => true,
            'data' => $data
        ]));
    }

}
