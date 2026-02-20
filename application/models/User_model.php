<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class User_model extends CI_Model {

    public function __construct() {
       parent::__construct();
       $this->load->database();
    }

 public function check_credentials($email, $password) {
    $user = $this->db
        ->select('id, username, email, password, role, phone,factory_id') 
        ->where('email', $email)
        ->get('users')
        ->row();

    if (!$user) {
        return "EMAIL_NOT_FOUND";
    }

    if (!password_verify($password, $user->password)) {
        return "INVALID_PASSWORD";
    }

    return $user;
}



    public function get_user_by_id($id) {
        return $this->db->where('id', $id)->get('users')->row();
    }


    public function update_user($data, $id) {
    return $this->db->where('id', $id)->update('users', $data);
   }

    public function get_all() {
        return $this->db->get($this->table)->result();
    }

    public function get_by_id($id) {
        return $this->db->where('id', $id)->get("users")->row();
    }

    public function insert($data) {
        return $this->db->insert("users", $data);
    }

    public function update_employee($id, $data) {
        return $this->db->where('id', $id)->update("users", $data);
    }

    public function delete_employee($id) {
        return $this->db->where('id', $id)->delete("users");
    }

    public function get_by_email($email) {
    return $this->db->where('email', $email)->get('users')->row();
    }


   public function get_by_email_and_role($email, $role) {
    return $this->db
        ->where(['email' => $email, 'role' => $role])
        ->get('users')
        ->row();
}


    public function get_employees_with_factory() 
    {

        $this->db->select('users.*, factories.name as factory_name');
        $this->db->from('users');
        $this->db->join('factories', 'users.factory_id = factories.id', 'left');
        $this->db->where_in('users.role', [2,3,4]); 
        return $this->db->get()->result();
    }

}
