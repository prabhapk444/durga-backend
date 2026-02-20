<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Color_matches extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(["Jwt_model", "User_model", "Color_matches_model"]);
        $this->load->helper("response");
    }

   
    private function authorize($allowCrud = false) {
        $decoded = $this->Jwt_model->get_authenticated_user();
        if (!$decoded) unauthorized("Invalid token");

        $decoded = (is_array($decoded)) ? (object)$decoded : $decoded;

        if (empty($decoded->uid)) unauthorized("Invalid token payload");

        $user = $this->User_model->get_by_id($decoded->uid);
        if (!$user) unauthorized("User not found");

        $user->role = (int) $user->role;

     
        if ($allowCrud && $user->role !== 1) {
            forbidden("Only admin can perform this action");
        }

        return $user;
    }


//    method for viewing all history
public function all_history() {
    $this->authorize(false);
    
    $limit = $this->input->get('limit') ?: 100;
    $history = $this->Color_matches_model->get_all_recent_updates($limit);
    
    send_success($history, "All color match history fetched");
}

  
   public function index() {
    $this->authorize();

    $data = $this->Color_matches_model->get_all_with_config();
    send_success($data, "Color matches fetched");
}


    
    public function create() {
         $user =  $this->authorize(true);
        $this->authorize(true); 

      $input = json_decode($this->input->raw_input_stream, true);

if (empty($input['name'])) bad_request("Name required");

$config = $this->Color_matches_model->get_product_config_by_name($input['name']);
if (!$config) bad_request("Product config not found for " . $input['name']);

$bigBox = (int) ($input['bigBox'] ?? 0);
$smallBox = $bigBox * $config->small_per_big_box;
$bundle = $bigBox / $config->big_boxes_per_bundle;

$data = [
    'name'      => $input['name'],
    'bigBox'    => $bigBox,
    'smallBox'  => $smallBox,
    'bundle'    => $bundle,
    'factory_id'=> $input['factory_id'],
    'is_active' => isset($input['is_active']) ? (int)$input['is_active'] : 1,
    'created_at'=> date("Y-m-d H:i:s"),
    'created_by'=> $user->id,
];

$id = $this->Color_matches_model->insert($data);
$data['id'] = $id;

send_success($data, "Color match added", 201);

    }


 
   public function update($id) {
   $user =  $this->authorize(true);

    $item = $this->Color_matches_model->get_by_id($id);
    if (!$item) not_found("Color match not found");

  $input = json_decode($this->input->raw_input_stream, true);

$config = $this->Color_matches_model->get_product_config_by_name($input['name'] ?? $item->name);
if (!$config) bad_request("Product config not found for " . ($input['name'] ?? $item->name));

$bigBox = isset($input['bigBox']) ? (int) $input['bigBox'] : $item->bigBox;
$smallBox = $bigBox * $config->small_per_big_box;
$bundle = $bigBox / $config->big_boxes_per_bundle;

$updateData = [
    "name"       => $input["name"] ?? $item->name,
    "bigBox"     => $bigBox,
    "smallBox"   => $smallBox,
    "bundle"     => $bundle,
    "factory_id" => $input["factory_id"] ?? $item->factory_id,
    "is_active"  => isset($input['is_active']) ? (int)$input['is_active'] : $item->is_active,
    "updated_by" => $user->id,
];

$this->Color_matches_model->update_item($id, $updateData);

$this->Color_matches_model->add_history([
    'color_match_id' => $id,
    'old_smallBox'   => $item->smallBox,
    'new_smallBox'   => $updateData['smallBox'],
    'old_bigBox'     => $item->bigBox,
    'new_bigBox'     => $updateData['bigBox'],
    'old_bundle'     => $item->bundle,
    'new_bundle'     => $updateData['bundle'],
    'updated_by'     => $user->id,
    'updated_at'     => date('Y-m-d H:i:s')
]);

send_success([], "Color match updated");

}



    
    public function delete($id) {
        $this->authorize(true); 

        $item = $this->Color_matches_model->get_by_id($id);
        if (!$item) not_found("Color match not found");

        $this->Color_matches_model->delete_item($id);

        send_success([], "Color match deleted");
    }


public function product_configs() {
    $this->authorize(false); 

    $configs = $this->Color_matches_model->get_product_configs();
    send_success($configs, "Product configs fetched");
}



public function create_product_config() {
    $this->authorize(false);

    $input = json_decode($this->input->raw_input_stream, true);

    if (empty($input['product_name'])) bad_request("Product name required");
    if (empty($input['small_per_big_box'])) bad_request("Small per big box required");
    if (empty($input['big_boxes_per_bundle'])) bad_request("Big boxes per bundle required");

    // prevent duplicate
    if ($this->Color_matches_model->get_product_config_by_name($input['product_name'])) {
        bad_request("Product config already exists");
    }

    $data = [
        'product_name' => $input['product_name'],
        'small_per_big_box' => (int)$input['small_per_big_box'],
        'big_boxes_per_bundle' => (int)$input['big_boxes_per_bundle'],
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ];

    $id = $this->Color_matches_model->insert_product_config($data);
    $data['id'] = $id;

    send_success($data, "Product config created", 201);
}


public function update_product_config($id) {
    $this->authorize(true);

    $config = $this->Color_matches_model->get_product_config_by_id($id);
    if (!$config) not_found("Product config not found");

    $input = json_decode($this->input->raw_input_stream, true);

    $updateData = [
        'product_name' => $input['product_name'] ?? $config->product_name,
        'small_per_big_box' => isset($input['small_per_big_box'])
            ? (int)$input['small_per_big_box']
            : $config->small_per_big_box,
        'big_boxes_per_bundle' => isset($input['big_boxes_per_bundle'])
            ? (int)$input['big_boxes_per_bundle']
            : $config->big_boxes_per_bundle,
        'updated_at' => date('Y-m-d H:i:s'),
    ];

    $this->Color_matches_model->update_product_config($id, $updateData);

    send_success([], "Product config updated");
}


public function delete_product_config($id) {
    $this->authorize(true);

    $config = $this->Color_matches_model->get_product_config_by_id($id);
    if (!$config) not_found("Product config not found");

    $this->Color_matches_model->delete_product_config($id);

    send_success([], "Product config deleted");
}



}
