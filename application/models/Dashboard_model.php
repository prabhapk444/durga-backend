<?php
defined("BASEPATH") or exit("no direct script access allowed");

class Dashboard_model extends CI_Model{
 public function __construct(){
    parent::__construct();
    $this->load->database();
 }

 public function get_total_orders(){
    return $this->db->count_all("orders");
 }

 public function get_today_orders($today){
   return $this->db->where('orderDate',$today)->count_all_results('orders');
 }

 public function get_total_amount(){
     return $this->db->select_sum('totalAmount')->get('orders')->row()->totalAmount ?? 0;
 }

 public function get_total_pending(){
    return $this->db->select_sum('pendingAmount')->get('orders')->row()->pendingAmount ?? 0;
 }

  public function get_finished_orders() {
    return $this->db->where('status', 'Completed')->count_all_results('factory_orders');
 }

 public function get_unfinished_orders() {
    return $this->db->where('status !=', 'Completed')->count_all_results('factory_orders');
 }

 public function get_assigned_orders() {
    return $this->db->where("JSON_LENGTH(assignedEmployees) >", 0)->count_all_results('factory_orders');
 }


 public function get_unassigned_orders() {
    return $this->db
    ->where("(assignedEmployees IS NULL OR JSON_LENGTH(assignedEmployees) = 0)", null, false)
    ->count_all_results('factory_orders');

}

public function get_sparkles_total() {
    return $this->db->where('factory_type', 'sparkle')
                    ->count_all_results('factory_orders');
}

public function get_colourmatches_total() {
    return $this->db->where('factory_type', 'color_match')
                    ->count_all_results('factory_orders');
}



public function get_sparkles_status_counts() {
    return [
        'pending' => $this->db->where('factory_type', 'sparkle')
                              ->where('status !=', 'Completed')
                              ->count_all_results('factory_orders'),

        'completed' => $this->db->where('factory_type', 'sparkle')
                                ->where('status', 'Completed')
                                ->count_all_results('factory_orders')
    ];
}


public function get_colourmatches_status_counts() {
    return [
        'pending' => $this->db->where('factory_type', 'color_match')
                              ->where('status !=', 'Completed')
                              ->count_all_results('factory_orders'),

        'completed' => $this->db->where('factory_type', 'color_match')
                                ->where('status', 'Completed')
                                ->count_all_results('factory_orders')
    ];
}



 public function get_total_employees() {
    return $this->db->where('role', 3)->count_all_results('users');
}

public function get_total_office_workers() {
    return $this->db->where('role', 2)->count_all_results('users');
}

public function get_transport_officer(){
   return $this->db->where('role' , 4)->count_all_results('users');
}


public function get_total_advance() {
    return $this->db->select_sum('advanceAmount')->get('orders')->row()->advanceAmount ?? 0;
}

public function get_employee_order($email)
{
    $sql = "
        SELECT factory_type, status, COUNT(*) as total
        FROM factory_orders
        WHERE JSON_CONTAINS(assignedEmployees, ?)
        GROUP BY factory_type, status
    ";

    $jsonEmail = json_encode($email);

    return $this->db->query($sql, [$jsonEmail])->result_array();
}



 
public function get_employee_order_stats($email)
{
    $rows = $this->get_employee_order($email);

    $totalAssigned     = 0;
    $completedOrders   = 0;
    $inProgressOrders  = 0;
    $pendingOrders     = 0;
    $dispatchedOrders  = 0;

    foreach ($rows as $row) {
        $count = (int)$row['total'];
        $totalAssigned += $count;

        switch ($row['status']) {

            case 'Completed':
                $completedOrders += $count;
                break;

            case 'Assigned':
            case 'In Progress':
                $inProgressOrders += $count;
                $pendingOrders += $count;
                break;

            case 'Dispatched':
                $dispatchedOrders += $count;
                break;
        }
    }

    return [
        'totalAssigned'    => $totalAssigned,
        'completedOrders'  => $completedOrders,
        'inProgressOrders' => $inProgressOrders,
        'pendingOrders'    => $pendingOrders,
        'dispatchedOrders' => $dispatchedOrders,
        'finishedOrders'   => $completedOrders,
        'orders'           => $rows
    ];
}

    
}