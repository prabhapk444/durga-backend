<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Sparkle_model extends CI_Model {

    protected $table = 'sparkles';

    public function get_all() {
        return $this->db->order_by('created_at','ASC')->get($this->table)->result();
    }

    public function get_by_id($id) {
        return $this->db->where('id',$id)->get($this->table)->row();
    }

    public function create($data) {
        $this->db->insert($this->table,$data);
        return $this->db->insert_id();
    }

    public function update($id,$data) {
        return $this->db->where('id',$id)->update($this->table,$data);
    }

    public function delete($id) {
        return $this->db->where('id',$id)->delete($this->table);
    }

    public function insert_update_history($data) {
        return $this->db->insert('sparkle_update_history',$data);
    }

    public function get_all_recent_updates($limit = 50) {
        $result = $this->db
            ->select('h.*, s.name sparkle_name, u.username updated_by_name')
            ->from('sparkle_update_history h')
            ->join('sparkles s','s.id = h.sparkle_id','left')
            ->join('users u','u.id = h.updated_by','left')
            ->order_by('h.updated_at','DESC')
            ->limit($limit)
            ->get()
            ->result();

        // Debug logging
        log_message('debug', 'get_all_recent_updates result count: ' . count($result));
        foreach ($result as $row) {
            log_message('debug', 'History ID: ' . $row->id . ', Sparkle ID: ' . ($row->sparkle_id ?? 'NULL') . ', Sparkle Name: ' . ($row->sparkle_name ?? 'NULL') . ', Updated By: ' . ($row->updated_by_name ?? 'NULL'));
        }

        return $result;
    }
}
