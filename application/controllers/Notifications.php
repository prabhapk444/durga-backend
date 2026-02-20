<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Notifications extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(['Notification_model', 'Jwt_model','Order_model']);
        $this->load->helper('response');
    }

    private function auth() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");
        if (!in_array($user->role, [1, 2, 3, 4])) forbidden("Not allowed");
        return $user;
    }

public function index() {
    $user = $this->auth();

    // Get orders assigned to employee (if employee role)
    $factoryOrderIds = [];

    if ($user->role == 3) { // employee role
        $orders = $this->Order_model->get_orders_assigned_to_employee($user->username);
        $factoryOrderIds = array_map(function($order) {
            return $order->factory_order_id;
        }, $orders);
    }

    $notifications = $this->Notification_model->get_user_notifications($user->email, $user->role, $factoryOrderIds);

    // map and send
    $result = array_map(function($n) {
        return [
            'id' => (string)$n->id,
            'type' => $n->type,
            'message' => $n->message,
            'orderId' => (string)$n->orderId,
            'createdAt' => $n->createdAt,
            'read' => (bool)$n->read,
        ];
    }, $notifications);

    send_success($result);
}



public function read($id) {
    $user = $this->auth();

    $notification = $this->db->where('id', $id)->get('notifications')->row();

    if (!$notification) {
        forbidden("Notification not found");
    }

    // Check if user is allowed to mark this notification as read
    $allowed = false;

    // Direct notification to user
    if (!empty($notification->userEmail) && $notification->userEmail === $user->email) {
        $allowed = true;
    }
    // Role-based notification
    else if ((int)$notification->target_role === (int)$user->role) {
        // For employees, check if they have access to the related order
        if ($user->role == 3) {
            $orders = $this->Order_model->get_orders_assigned_to_employee($user->username);
            $factoryOrderIds = array_map(function($order) {
                return $order->factory_order_id;
            }, $orders);

            if (in_array($notification->orderId, $factoryOrderIds)) {
                $allowed = true;
            }
        } else {
            // For other roles (admin, manager, etc.), allow access
            $allowed = true;
        }
    }

    if (!$allowed) {
        forbidden("You don't have permission to mark this notification as read");
    }

    $this->db->where('id', $id)->update('notifications', ['read' => 1]);

    send_success([], "Notification marked as read successfully");
}


public function mark_all_read() {
    $user = $this->auth();

    $this->db->where('read', 0);
    $this->db->group_start()
        ->where('userEmail', $user->email)
        ->or_group_start()
            ->where('target_role', (int)$user->role);

            if ($user->role == 3) {
                $orders = $this->Order_model->get_orders_assigned_to_employee($user->username);
                $factoryOrderIds = array_column($orders, 'factory_order_id');

                if (!empty($factoryOrderIds)) {
                    $this->db->where_in('orderId', $factoryOrderIds);
                }
            }

        $this->db->group_end()
    ->group_end();

    $this->db->update('notifications', ['read' => 1]);

    send_success([], "All accessible notifications marked as read successfully");
}




}
