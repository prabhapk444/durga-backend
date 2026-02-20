<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Notification_model extends CI_Model {

    public function __construct() {
        parent::__construct();
        $this->load->database();
    }

  public function create($data) {
    $data['createdAt'] = date('Y-m-d H:i:s');
    $data['read'] = 0;
    return $this->db->insert('notifications', $data);
}

public function get_user_notifications($email, $role, $factoryOrderIds = []) {
    $this->db->group_start();
    
    // Notifications specifically for this user
    $this->db->where('userEmail', $email);
    
    // OR notifications for this role with optional factory order filtering
    $this->db->or_group_start();
        $this->db->where('target_role', (int)$role);
        
        if (!empty($factoryOrderIds)) {
            $this->db->where_in('orderId', $factoryOrderIds);
        }
    $this->db->group_end();
    
    $this->db->group_end();

    return $this->db
        ->order_by('id', 'DESC')
        ->get('notifications')
        ->result();
}


public function create_unique($data) {

    $where = [
        'type' => $data['type'],
        'orderId' => $data['orderId'] ?? null,
        'target_role' => $data['target_role'] ?? null
    ];

    if (isset($data['userEmail']) && !empty($data['userEmail'])) {
        $where['userEmail'] = $data['userEmail'];
    }

    $exists = $this->db->where($where)->get('notifications')->row();

    if ($exists) {
        return false;
    }

    $data['createdAt'] = date('Y-m-d H:i:s');
    $data['read'] = 0;

    $inserted = $this->db->insert('notifications', $data);

  
    return $inserted;
}


public function delete_old_read_notifications($days = 30) {
    $dateLimit = date('Y-m-d H:i:s', strtotime("-$days days"));
    $this->db->where('read', 1);
    $this->db->where('createdAt <', $dateLimit);
    return $this->db->delete('notifications');
}



    public function get_all() {
        return $this->db->order_by('id', 'DESC')->get('notifications')->result();
    }

   public function mark_read($id) {
    return $this->db->where('id', $id)->update('notifications', ['read' => 1]);
}

public function mark_all_read($email) {
    return $this->db->where('userEmail', $email)->update('notifications', ['read' => 1]);
}


}
