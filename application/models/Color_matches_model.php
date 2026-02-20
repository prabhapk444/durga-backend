<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Color_matches_model extends CI_Model {

    public function __construct(){
    parent::__construct();
    $this->load->database();
 }

    private $table = "color_matches";

    public function get_all() {
        return $this->db->order_by("id", "DESC")->get($this->table)->result();
    }

    public function get_by_id($id) {
        return $this->db->where("id", $id)->get($this->table)->row();
    }

    public function insert($data) {
        $this->db->insert($this->table, $data);
        return $this->db->insert_id();
    }

    public function update_item($id, $data) {
        return $this->db->where("id", $id)->update($this->table, $data);
    }

    public function delete_item($id) {
        return $this->db->where("id", $id)->delete($this->table);
    }
   
      public function get($id) {
        return $this->db->where('id', $id)->get($this->table)->row();
    }

    public function add_history($data) {
    return $this->db->insert('color_match_update_history', $data);
}


public function get_all_recent_updates($limit = 100) {
    return $this->db
        ->select('h.*, c.name as color_match_name, u.username as updated_by_name')
        ->from('color_match_update_history h')
        ->join('color_matches c', 'c.id = h.color_match_id', 'left')
        ->join('users u', 'u.id = h.updated_by', 'left')
        ->order_by('h.updated_at', 'DESC')
        ->limit($limit)
        ->get()
        ->result();
}

public function get_product_config_by_name($name) {
    return $this->db->where('product_name', $name)->get('product_configs')->row();
}

public function get_product_configs() {
    return $this->db->order_by('product_name', 'DESC')->get('product_configs')->result();
}



    public function get_product_config_by_id($id) {
        return $this->db
            ->where('id', $id)
            ->get('product_configs')
            ->row();
    }

    public function get_all_with_config() {
    return $this->db
        ->select('
            cm.*,
            pc.small_per_big_box,
            pc.big_boxes_per_bundle
        ')
        ->from('color_matches cm')
        ->join(
            'product_configs pc',
            'pc.product_name = cm.name',
            'left'
        )
        ->order_by('cm.id', 'DESC')
        ->get()
        ->result();
}


  
    public function insert_product_config($data) {
        $this->db->insert('product_configs', $data);
        return $this->db->insert_id();
    }

    public function update_product_config($id, $data) {
        return $this->db
            ->where('id', $id)
            ->update('product_configs', $data);
    }

    public function delete_product_config($id) {
        return $this->db
            ->where('id', $id)
            ->delete('product_configs');
    }
   
}
