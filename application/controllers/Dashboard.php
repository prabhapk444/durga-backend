<?php
defined("BASEPATH") or exit("no direct script access allowed");

class Dashboard extends CI_Controller{
    public function __construct(){
        parent::__construct();
        $this->load->model(['Dashboard_model','Jwt_model','Order_model','Dispatch_model']);
        $this->load->helper('response');
    }

     private function auth_role_check() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || !in_array($user->role, [1,2])) {
            forbidden("not allowed");
        }
        return $user;
    }

    public function overview() {
$user = $this->auth_role_check();
    

    $today = date("Y-m-d");

    $data = [
        "stats" => [
            'totalOrders'           => $this->Dashboard_model->get_total_orders(),
            'todayOrders'           => $this->Dashboard_model->get_today_orders($today),
            'totalAmount'           => (int)$this->Dashboard_model->get_total_amount(),
            'totalAdvance'          => (int)$this->Dashboard_model->get_total_advance(),
            'totalPending'          => (int)$this->Dashboard_model->get_total_pending(),
            'finishedOrders'        => $this->Dashboard_model->get_finished_orders(),
            'unfinishedOrders'      => $this->Dashboard_model->get_unfinished_orders(),
            'assignedOrders'        => $this->Dashboard_model->get_assigned_orders(),
            'unassignedOrders'      => $this->Dashboard_model->get_unassigned_orders(),
            'totalEmployees'        => $this->Dashboard_model->get_total_employees(),
            'totalOfficeWorkers'    => $this->Dashboard_model->get_total_office_workers(),
            'totalTransportOfficer' => $this->Dashboard_model->get_transport_officer(),
            'sparklesTotal'         => $this->Dashboard_model->get_sparkles_total(),
            'colourmatchesTotal'    => $this->Dashboard_model->get_colourmatches_total(),
            'sparklesStatus'        => $this->Dashboard_model->get_sparkles_status_counts(),
            'colourmatchesStatus'   => $this->Dashboard_model->get_colourmatches_status_counts(),
        ],

        "pendingAmounts" => $this->Order_model->get_pending_amount_orders(),

        "dispatches" => $this->Dispatch_model->get_pending_dispatches(),

        "upcomingDeliveries" => $this->Order_model->get_upcoming_orders()
    ];

    send_success($data, "Dashboard overview loaded");
}


    
}