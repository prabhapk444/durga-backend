<?php
defined('BASEPATH') or exit("No direct script access allowed");

class Sparkles extends CI_Controller {

    public function __construct(){
        parent::__construct();
        $this->load->model(["Jwt_model","Sparkle_model","User_model"]);
        $this->load->helper("response");
        header("Content-Type: application/json");
    }

    private function authorize(){
        $decoded = $this->Jwt_model->get_authenticated_user();
        if(!$decoded) unauthorized("Invalid token");

        $user = $this->User_model->get_by_id($decoded->uid);
        if(!$user) unauthorized("User not found");

        return $user;
    }

    public function index(){
        $this->authorize();
        send_success($this->Sparkle_model->get_all());
    }

    public function all_history() {
    $this->authorize(false);

    $limit = $this->input->get('limit') ?: 50;
    $history = $this->Sparkle_model->get_all_recent_updates($limit);

    

    send_success($history);
}
  
    public function create(){
        $user = $this->authorize();
        $input = json_decode(file_get_contents("php://input"), true);

        if (
            empty($input['name']) ||
            !isset($input['box']) ||
            !isset($input['box_per_bundle'])
        ) {
            bad_request("Required fields missing");
        }

        $box = (int)$input['box'];
        $boxPerBundle = (int)$input['box_per_bundle'];

        if ($boxPerBundle <= 0)
            bad_request("Box per bundle must be greater than zero");

        //  AUTO CALCULATION
        $bundle = floor($box / $boxPerBundle);

        $data = [
            "name"           => $input['name'],
            "box"            => $box,
            "box_per_bundle" => $boxPerBundle,
            "bundle"         => $bundle,
            "factory_id"     => $input['factory_id'],
            "is_active"      => isset($input['is_active']) ? (int)$input['is_active'] : 1,
            "created_by"     => $user->id,
        ];

        $id = $this->Sparkle_model->create($data);
        send_success(
            $this->Sparkle_model->get_by_id($id),
            "Sparkle created successfully",
            201
        );
    }

 
    public function update($id){
        $user = $this->authorize();
        $input = json_decode(file_get_contents("php://input"), true);

        $sparkle = $this->Sparkle_model->get_by_id($id);
        if(!$sparkle) not_found("Sparkle not found");

        $box = isset($input['box']) ? (int)$input['box'] : $sparkle->box;
        $boxPerBundle = isset($input['box_per_bundle'])
            ? (int)$input['box_per_bundle']
            : $sparkle->box_per_bundle;

        if ($boxPerBundle <= 0)
            bad_request("Invalid box per bundle");

        $bundle = floor($box / $boxPerBundle);

        $data = [
            "name"           => $input['name'] ?? $sparkle->name,
            "box"            => $box,
            "box_per_bundle" => $boxPerBundle,
            "bundle"         => $bundle,
            "is_active"      => isset($input['is_active']) ? (int)$input['is_active'] : $sparkle->is_active,
            "factory_id"     => $input['factory_id'],
            "updated_by"     => $user->id,
        ];

        $this->Sparkle_model->update($id, $data);


        if (isset($input['box']) || isset($input['box_per_bundle'])) {
            $this->Sparkle_model->insert_update_history([
                'sparkle_id' => $id,
                'old_box'    => $sparkle->box,
                'new_box'    => $box,
                'old_bundle' => $sparkle->bundle,
                'new_bundle' => $bundle,
                'updated_by' => $user->id
            ]);
        }

        send_success(
            $this->Sparkle_model->get_by_id($id),
            "Sparkle updated successfully"
        );
    }

    public function delete($id){
        $this->authorize();
        $this->Sparkle_model->delete($id);
        send_success([], "Sparkle deleted");
    }
}
