<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Factory_model extends CI_Model {

     public function __construct() {
        parent::__construct();
        $this->load->database();
    }


    public function get_all() {
        return $this->db->order_by('id','DESC')->get('factories')->result();
    }

    public function insert_factory($name) {
        return $this->db->insert('factories', [
            'name' => $name
        ]);
    }
}
