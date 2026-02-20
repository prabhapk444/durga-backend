<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Orders extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model(['Order_model', 'Jwt_model','User_model','Notification_model']);
        $this->load->helper('response');
        $this->load->database();
    }

    private function auth_role_check() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || !in_array($user->role, [1,2,3,4])) {
            forbidden("not allowed");
        }
        return $user;
    }


  public function create() {
        $user = $this->auth_role_check();

        $input = json_decode(trim(file_get_contents('php://input')), true);

        
        if (empty($input['customerName']) || empty($input['mobile'])) {
            bad_request("Customer name and mobile are required");
        }

       
        $this->db->trans_begin();

   
        $orderData = [
            'customerName'   => $input['customerName'],
            'mobile'         => $input['mobile'],
            'ref_no'         => $input['ref_no'],
            'city'           => $input['city'] ?? null,
            'transport_name' => $input['transport_name'] ?? null,
            'orderDate'      => $input['orderDate'] ?? date('Y-m-d'),
            'deliveryDate'   => $input['deliveryDate'] ?? date('Y-m-d', strtotime('+7 days')),
            'priority'       => in_array($input['priority'], ['Normal','Urgent']) ? $input['priority'] : 'Normal',
            'description'    => $input['description'] ?? null,
            'pendingAmount'  => $input['pendingAmount'] ?? null,
            'totalAmount'    => $input['totalAmount'] ?? 0,
            'advanceAmount'  => $input['advanceAmount'] ?? 0,
            'paymentMode'    => $input['paymentMode'] ?? null,
        ];

        $order_id = $this->Order_model->insert_order($orderData);
        if (!$order_id) {
            $this->db->trans_rollback();
            send_error("Failed to create order");
            return;
        }

 
        $factories = [];

        if (!empty($input['sparkles']) && is_array($input['sparkles'])) {
            $factories[] = ['factory_type' => 'sparkle', 'items' => $input['sparkles']];
        }
        if (!empty($input['colorMatches']) && is_array($input['colorMatches'])) {
            $factories[] = ['factory_type' => 'color_match', 'items' => $input['colorMatches']];
        }

        foreach ($factories as $factory) {
            $factory_order_data = [
                'order_id' => $order_id,
                'factory_type' => $factory['factory_type'],
                'status' => 'pending',

        
            ];
            $factory_order_id = $this->Order_model->insert_factory_order($factory_order_data);
            if (!$factory_order_id) {
                $this->db->trans_rollback();
                send_error("Failed to create factory order");
                return;
            }

            foreach ($factory['items'] as $item) {
                // Validate item keys, default 0 if missing
                $order_item_data = [
                    'factory_order_id' => $factory_order_id,
                    'item_id'          => $item[$factory['factory_type'] === 'sparkle' ? 'sparkle_id' : 'color_id'] ?? '',
                    'box'              => $item['box'] ?? 0,
                    'bundle'           => $item['bundle'] ?? 0,
                    'bigBox'           => $item['bigBox'] ?? 0,
                    
                ];
                $res = $this->Order_model->insert_order_item($order_item_data);
                if (!$res) {
                    $this->db->trans_rollback();
                    send_error("Failed to create order item");
                    return;
                }
            }
        }

        // Commit transaction if all good
        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            send_error("Failed to create order due to DB error");
            return;
        } else {
            $this->db->trans_commit();
            send_success(['order_id' => $order_id], "Order created successfully");
        }
    }


    public function get_orders() {
    $user = $this->auth_role_check();

    // Use optimized method that uses JOINs and batch queries instead of N+1 queries
    $orders = $this->Order_model->get_orders_optimized();

    send_success($orders);
}


public function update($order_id) {
    $user = $this->auth_role_check();

    $input = json_decode(trim(file_get_contents('php://input')), true);

    if (empty($order_id)) {
        bad_request("Order ID is required");
    }

    if (empty($input['customerName']) || empty($input['mobile'])) {
        bad_request("Customer name and mobile are required");
    }

    $this->db->trans_begin();

    // Update main order data
    $orderData = [
        'customerName'   => $input['customerName'],
        'mobile'         => $input['mobile'],
        'ref_no'         => $input['ref_no'],
        'city'           => $input['city'] ?? null,
        'transport_name' => $input['transport_name'] ?? null,
        'orderDate'      => $input['orderDate'] ?? date('Y-m-d'),
        'deliveryDate'   => $input['deliveryDate'] ?? date('Y-m-d', strtotime('+7 days')),
        'priority'       => in_array($input['priority'], ['Normal','Urgent']) ? $input['priority'] : 'Normal',
        'description'    => $input['description'] ?? null,
        'totalAmount'    => $input['totalAmount'],
        'advanceAmount'  => $input['advanceAmount'],
        'pendingAmount'  => $input['pendingAmount'],
        'paymentMode'    => $input['paymentMode'] ?? null,
    ];

    $updated = $this->Order_model->update_order_table($order_id, $orderData);
    if (!$updated) {
        $this->db->trans_rollback();
        send_error("Failed to update order");
        return;
    }

    // Handle each factory type
    $factories = [];
    if (!empty($input['sparkles']) && is_array($input['sparkles'])) {
        $factories[] = ['factory_type' => 'sparkle', 'items' => $input['sparkles']];
    }
    if (!empty($input['colorMatches']) && is_array($input['colorMatches'])) {
        $factories[] = ['factory_type' => 'color_match', 'items' => $input['colorMatches']];
    }

    foreach ($factories as $factory) {
        // Check if factory order exists for this order and factory_type
        $existing_factory_order = $this->Order_model->get_factory_order_by_order_and_type($order_id, $factory['factory_type']);

        if ($existing_factory_order) {
            // Update existing factory order's status fields if needed
            $factory_order_id = $existing_factory_order->factory_order_id;

            $update_data = [
                'status' => $existing_factory_order->status,  // or preserve existing? adjust as per your logic
             
            
            ];
            $this->Order_model->update_factory_order($factory_order_id, $update_data);
        } else {
            // Insert new factory order
            $factory_order_data = [
                'order_id' => $order_id,
                'factory_type' => $factory['factory_type'],
                'status' => $factory['pending'],
            
            ];
            $factory_order_id = $this->Order_model->insert_factory_order($factory_order_data);
            if (!$factory_order_id) {
                $this->db->trans_rollback();
                send_error("Failed to create factory order");
                return;
            }
        }

        // Insert or update order items for this factory order
        foreach ($factory['items'] as $item) {
            $item_id = $item['item_id'] ?? '';
            if (!$item_id) continue;

            $existing_order_item = $this->Order_model->get_order_item_by_factory_order_and_item($factory_order_id, $item_id);

            $order_item_data = [
                'factory_order_id' => $factory_order_id,
                'item_id'          => $item_id,
                'box'              => $item['box'] ?? 0,
                'bundle'           => $item['bundle'] ?? 0,
                'bigBox'           => $item['bigBox'] ?? 0,
            ];

            if ($existing_order_item) {
                $res = $this->Order_model->update_order_item($existing_order_item->id, $order_item_data);
            } else {
                $res = $this->Order_model->insert_order_item($order_item_data);
            }

            if (!$res) {
                $this->db->trans_rollback();
                send_error("Failed to update/create order item");
                return;
            }
        }

        // After processing all items, delete removed ones
        $incoming_item_ids = array_map(fn($i) => $i['item_id'], $factory['items']);
        $existing_items = $this->Order_model->get_order_items_by_factory_order_id($factory_order_id);

        foreach ($existing_items as $existing_item) {
            if (!in_array($existing_item->item_id, $incoming_item_ids)) {
                $this->Order_model->delete_order_item($existing_item->id);
            }
        }
    }

    if ($this->db->trans_status() === FALSE) {
        $this->db->trans_rollback();
        send_error("Failed to update order due to DB error");
        return;
    } else {
        $this->db->trans_commit();
        send_success(['order_id' => $order_id], "Order updated successfully");
    }
}



public function index() {
    $this->auth_role_check();

    $dispatch_permission = $this->input->get('dispatch_permission');

    // Use optimized method with JOINs - single query instead of N+1
    $orders = $this->Order_model->get_orders_optimized($dispatch_permission);

    send_success($orders);
}






    public function show($id) {
        $this->auth_role_check();
        $order = $this->Order_model->get_order($id);
        if (!$order) not_found("Order not found");
        send_success($order);
    }

    
  

   

     public function assign()
{
    $user = $this->auth_role_check(); // your auth check, adapt as needed
    $input = json_decode($this->input->raw_input_stream, true);

    $orderId = $input['orderId'] ?? null;
    $employees = $input['employees'] ?? [];
    $factoryType = $input['factoryType'] ?? null;  // get factory_type from request

    if (!$orderId) {
        bad_request("Order ID required");
    }

    if (!$factoryType) {
        bad_request("Factory type required");
    }

    // Validate employees
   // Validate employees (EMAIL based)
foreach ($employees as $email) {
    $emp = $this->User_model->get_by_email_and_role($email, 3); // role 3 = employee
    if (!$emp) {
        bad_request("Invalid employee email: $email");
    }
}


    // Prepare update data
    $updateData = [
        'assignedEmployees' => $employees,  // pass as array, update_order_factory will encode to JSON
        'status' => 'Assigned',
    ];

    // Update the factory_orders table (you'll create this method in your model)
    $updated = $this->Order_model->update_order_factory($orderId, $factoryType, $updateData);

    if (!$updated) {
        internal_error("Failed to assign employees");
    }
    
    foreach ($employees as $email) {

    $emp = $this->User_model->get_by_email_and_role($email, 3);
    if (!$emp) continue;

    $this->Notification_model->create_unique([
        'type'       => 'order_assigned',
        'message'    => "Order #$orderId has been assigned to you.",
        'orderId'    => $orderId,
        'target_role'=> 3,
        'userEmail'  => $email
    ]);
}



    send_success([], "Employees assigned successfully");
}




 public function add_payment() {
    $this->auth_role_check();  

    $input = json_decode($this->input->raw_input_stream, true);

    $orderId = $input['orderId'] ?? null;
    $amount = $input['amount'] ?? 0;
    $mode = $input['mode'] ?? '';
    $date = $input['date'] ?? '';


    if (!$orderId || !$amount) {
        
        $this->output
             ->set_status_header(400)
             ->set_content_type('application/json')
             ->set_output(json_encode(['status' => false, 'message' => 'Order ID and amount required']));
        return;
    }

    $paymentData = [
        'order_id' => $orderId,
        'amount' => $amount,
        'mode' => $mode,
        'date' => $date,
    ];


    $inserted = $this->Order_model->add_payment($paymentData);

    if (!$inserted) {
        $this->output
             ->set_status_header(500)
             ->set_content_type('application/json')
             ->set_output(json_encode(['status' => false, 'message' => 'Failed to add payment']));
        return;
    }


    $order = $this->Order_model->get_order($orderId);
    $pending = max(0, $order->pendingAmount - $amount);

    $this->Order_model->update_order_amounts($orderId, ['pendingAmount' => $pending]);


    $this->output
         ->set_content_type('application/json')
         ->set_output(json_encode(['status' => true, 'message' => 'Payment added']));
}


  public function update_status($order_id = null) {
    $this->auth_role_check();

    if (!$order_id) bad_request("Order ID required");

    $input = json_decode($this->input->raw_input_stream, true);

    $status = $input['status'] ?? null;
    $factory_order_id = $input['factory_order_id'] ?? null;

    if (!$status) bad_request("Status required");
    if (!$factory_order_id) bad_request("Factory order ID required");

    // Fetch the specific factory order
    $factory_order = $this->db
        ->where('factory_order_id', $factory_order_id)
        ->where('order_id', $order_id)
        ->get('factory_orders')
        ->row();

    if (!$factory_order) bad_request("Factory order not found");

    if ($factory_order->status === "Completed") {
        bad_request("This factory order is already completed and cannot be updated anymore.");
    }

    // Update status for that factory order
    $this->db->where('factory_order_id', $factory_order_id)->update('factory_orders', [
        'status' => $status
    ]);

    send_success([], "Status updated");
}


  public function update_delivery_date($orderId = null) {
    $this->auth_role_check();

    $input = json_decode($this->input->raw_input_stream, true);

    if (!$orderId) bad_request("Order ID required");

    $deliveryDate = $input['deliveryDate'] ?? null;

    if (!$deliveryDate) bad_request("Delivery date required");

    // Update orders table, not factory_orders
    $this->Order_model->update_order_delivery_date($orderId, $deliveryDate);
    send_success([], "Delivery date updated");
}


 public function upcoming() {

    $auth_user = $this->auth_role_check();
    if (!$auth_user) {
        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                "status" => false,
                "message" => "Unauthorized"
            ]));
    }

    $orders = $this->Order_model->get_upcoming_orders();

   

    return $this->output
        ->set_content_type('application/json')
        ->set_output(json_encode([
            "status" => true,
            "data" => $orders
        ]));
}





 public function assigned_to_employee() {
    $user = $this->auth_role_check(); 

    if (!$user) {
        return $this->output
            ->set_status_header(401)
            ->set_output(json_encode(['status' => false, 'message' => 'Unauthorized']));
    }


    $email = $user->email;

    // Use optimized method - batch fetches all data instead of N+1 queries
    $orders = $this->Order_model->get_orders_assigned_to_employee_optimized($email);

    return $this->output
        ->set_content_type('application/json')
        ->set_output(json_encode(['status' => true, 'data' => $orders]));
}

public function request_dispatch($factory_order_id)
{
    $user = $this->auth_role_check();

    if (!$user) {
        bad_request("invalid employee id");
    }

   
    if (!isset($user->role) || $user->role != 3) {
        forbidden("Only employees can request dispatch");
    }

    $update = $this->Order_model->update_dispatch_permission($factory_order_id, "Requested");

    if ($update) {
        echo json_encode(["status" => true, "message" => "Dispatch request sent"]);
    } else {
        echo json_encode(["status" => false, "message" => "Unable to update"]);
    }
}


 public function approve_dispatch($factory_order_id)
{
    $user = $this->auth_role_check();

    if (!$user) bad_request("invalid admin id");
    if ($user->role != 1) forbidden("Only admins can approve dispatch");

    $input = json_decode(trim(file_get_contents('php://input')), true);
    $status = $input['status'] ?? null;

    if (!in_array($status, ["Approved", "Rejected"])) {
        bad_request("Invalid status");
    }

    $update = $this->Order_model->update_dispatch_permission($factory_order_id, $status);

    if ($update) {
        echo json_encode(["status" => true, "message" => "Dispatch $status"]);
    } else {
        echo json_encode(["status" => false, "message" => "Failed to update"]);
    }
}



public function dispatchable()
{
    $this->auth_role_check();

    $orders = $this->Order_model->get_dispatchable_orders();

    if (!$orders) {
        return send_success([]);
    }

    return send_success($orders);
}


public function dispatches($orderId) {
    $this->auth_role_check(); 
    
    $this->load->model('Dispatch_model');
    $dispatches = $this->Dispatch_model->getDispatchesForOrder($orderId);

    if ($dispatches !== null) {
        send_success($dispatches);
    } else {
        send_error("No dispatches found for order ID $orderId", 404);
    }
}




}
