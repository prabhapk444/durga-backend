<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Dispatches extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(['Dispatch_model','Order_model','Sparkle_model','Color_matches_model','Jwt_model']);
        $this->load->helper('response');
    }

      private function auth_role_check() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || !in_array($user->role, [1,2,3,4])) {
            forbidden("not allowed");
        }
        return $user;
    }



   
    public function create_direct() {
        $user = $this->auth_role_check();
        
       

        $input = json_decode($this->input->raw_input_stream, true);
        $factory_order_id = $input['factory_order_id'] ?? null;
        $items = $input['items'] ?? [];

        if (!$factory_order_id || empty($items)) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Factory order ID and items are required'
                ]));
        }

        $result = $this->Dispatch_model->create_dispatch_direct(
            $factory_order_id,
            $items,
            $user->uid
        );

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => $result,
                'message' => $result ? 'Dispatch created and approved successfully' : 'Failed to create dispatch'
            ]));
    }

   public function create_request() {
    $user = $this->auth_role_check();

    $input = json_decode($this->input->raw_input_stream, true);
    $factory_order_id = $input['factory_order_id'] ?? null;
    $items = $input['items'] ?? [];

    if (!$factory_order_id || empty($items)) {
        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => false,
                'message' => 'Factory order ID and items are required'
            ]));
    }

    $result = $this->Dispatch_model->create_dispatch_request(
        $factory_order_id,
        $items,
        $user->uid
    );

    if ($result) {
        // Prepare notification message
        $message = "New dispatch request created empoyee";

        // Insert notifications for Admin and Office roles
        $this->load->model('Notification_model');

        foreach ([1, 2] as $role_id) {
           $this->Notification_model->create([
    'type' => 'dispatch_request',
    'message' => $message,
    'orderId' => $factory_order_id,
    'target_role' => $role_id
]);

        }
    }

    return $this->output
        ->set_content_type('application/json')
        ->set_output(json_encode([
            'status' => $result,
            'message' => $result ? 'Dispatch request submitted' : 'Failed to submit request'
        ]));
}


public function restore_items()
{
    $user = $this->auth_role_check();

    // Only Admin / Office
    if (!in_array($user->role, [1, 2])) {
        return forbidden("Unauthorized");
    }

    $input = json_decode($this->input->raw_input_stream, true);
    $item_ids = $input['item_ids'] ?? [];
    $factory_order_id = $input['factory_order_id'] ?? null;

    if (empty($item_ids) || !$factory_order_id) {
        return error_response("Item IDs and Factory Order ID required");
    }

    $result = $this->Dispatch_model->restore_dispatched_items(
        $factory_order_id,
        $item_ids,
        $user->uid
    );

    success_response([
        'status' => $result,
        'message' => $result ? 'Items restored successfully' : 'Restore failed'
    ]);
}


    /**
     * Admin approves pending dispatches
     * POST /dispatches/approve
     */
    public function approve() {
        $user = $this->auth_role_check();
        
       

       $input = json_decode($this->input->raw_input_stream, true);
$dispatches = $input['dispatches'] ?? [];

if (empty($dispatches)) {
    return response(false, 'Dispatch data required');
}

$result = $this->Dispatch_model->approve_dispatches($dispatches, $user->uid);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => $result,
                'message' => $result ? 'Dispatches approved successfully' : 'Failed to approve'
            ]));
    }

    /**
     * Admin rejects pending dispatches
     * POST /dispatches/reject
     */
    public function reject() {
        $user = $this->auth_role_check();
        
       

        $input = json_decode($this->input->raw_input_stream, true);
        $dispatch_ids = $input['dispatch_ids'] ?? [];
        $reason = $input['reason'] ?? null;

        if (empty($dispatch_ids)) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Dispatch IDs are required'
                ]));
        }

$result = $this->Dispatch_model->reject_dispatches(
    $dispatch_ids,
    $user->uid,
    $reason
);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => $result,
                'message' => $result ? 'Dispatches rejected successfully' : 'Failed to reject'
            ]));
    }

    /**
     * Get dispatches for a factory order
     * GET /factory_orders/:id/dispatches
     */
    public function get_by_factory_order($factory_order_id) {
        $user = $this->auth_role_check();
        
        

        $dispatches = $this->Dispatch_model->get_dispatches_by_factory_order($factory_order_id);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $dispatches
            ]));
    }

    /**
     * Get dispatch history for a factory order
     * GET /factory_orders/:id/dispatch-history
     */
    public function get_history($factory_order_id) {
        $user = $this->auth_role_check();
        
       
        $history = $this->Dispatch_model->get_full_dispatch_history($factory_order_id);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $history
            ]));
    }

    /**
     * Get all pending dispatch requests (for admin dashboard)
     * GET /dispatches/pending
     */
    public function get_pending() {
        $user = $this->auth_role_check();
        
        
        $pending = $this->Dispatch_model->get_pending_dispatches();

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $pending
            ]));
    }

   public function approved() {
    $user = $this->auth_role_check();

   
    if ($user->role != 3) {
        return forbidden("Unauthorized");
    }

    $data = $this->Dispatch_model->get_approved_dispatches_by_factory($user->factory_id);

    success_response($data);
}


    /**
     * Get remaining quantities for a factory order
     * GET /factory_orders/:id/remaining
     */
    public function get_remaining($factory_order_id) {
        $user = $this->auth_role_check();
        
        
        $remaining = $this->Dispatch_model->get_remaining_quantities($factory_order_id);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $remaining
            ]));
    }

    public function update_transport_status($id)
{
  $status = $this->input->json('transport_status');

  $this->db->where('factory_order_id', $id)
           ->update('factory_orders', [
             'transport_status' => $status
           ]);

  return $this->respond([
    'status' => true,
    'message' => 'Transport status updated'
  ]);
}

}
