<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Order_model extends CI_Model {
    protected $table = 'orders';

    public function __construct(){
        parent::__construct();
        $this->load->database();
        $this->load->model(['Notification_model','Dispatch_model']);
    }

      public function insert_order($data) {
        $this->db->insert('orders', $data);
        return $this->db->insert_id();
    }

    public function insert_factory_order($data) {
        $this->db->insert('factory_orders', $data);
        return $this->db->insert_id();
    }

    public function insert_order_item($data) {
        return $this->db->insert('order_items', $data);
    }


public function get_all_orders() {
    return $this->db->order_by('orderDate', 'DESC')->get('orders')->result_array();
}


public function get_factory_orders_with_items($order_id, $factory_type) {
    // Get factory_orders of this type
    $factory_orders = $this->db
        ->where('order_id', $order_id)
        ->where('factory_type', $factory_type)
        ->get('factory_orders')
        ->result_array();

    foreach ($factory_orders as &$fo) {
        // Get related order_items
        $fo['items'] = $this->db
            ->where('factory_order_id', $fo['factory_order_id'])
            ->get('order_items')
            ->result_array();
    }
    return $factory_orders;
}


public function get_factory_order_by_order_and_type($order_id, $factory_type) {
    return $this->db
        ->get_where('factory_orders', ['order_id' => $order_id, 'factory_type' => $factory_type])
        ->row();
}

public function update_order_table($order_id, $data) {
    return $this->db
        ->where('order_id', $order_id)
        ->update('orders', $data);
}


public function update_factory_order($factory_order_id, $data) {
    $this->db->where('factory_order_id', $factory_order_id);
    return $this->db->update('factory_orders', $data);
}

public function get_order_item_by_factory_order_and_item($factory_order_id, $item_id) {
    return $this->db
        ->get_where('order_items', ['factory_order_id' => $factory_order_id, 'item_id' => $item_id])
        ->row();
}

public function update_order_item($order_item_id, $data) {
    $this->db->where('id', $order_item_id);
    return $this->db->update('order_items', $data);
}





  public function get_orders() {
    $orders = $this->db->order_by('order_id', 'DESC')->get('orders')->result_array();

    $result = [];

    foreach ($orders as $o) {
        // Decode order-level assignedEmployees
        $o['assignedEmployees'] = !empty($o['assignedEmployees'])
            ? json_decode($o['assignedEmployees'], true)
            : [];

        // Auto-fill delivery date (+7 days)
        if (empty($o['deliveryDate']) && !empty($o['orderDate'])) {
            $delivery = date('Y-m-d', strtotime($o['orderDate'] . ' +7 days'));
            $this->db->where('order_id', $o['order_id'])->update('orders', [
                'deliveryDate' => $delivery
            ]);
            $o['deliveryDate'] = $delivery;
        }

        // Payments
        $o['payments'] = $this->db
            ->where('order_id', $o['order_id'])
            ->get('payments')
            ->result_array();

        // Fetch factory orders
        $factory_orders = $this->db
            ->where('order_id', $o['order_id'])
            ->get('factory_orders')
            ->result_array();

       $allCompleted = true;

if (!empty($factory_orders)) {
    foreach ($factory_orders as $fo) {
        if ($fo['status'] !== 'Completed') {
            $allCompleted = false;
            break;
        }
    }
} else {
    $allCompleted = false;
}

$o['all_factories_completed'] = $allCompleted;


        // Group factory_orders by type
        $factory_types = [];
        foreach ($factory_orders as $fo) {
            $fo['assignedEmployees'] = !empty($fo['assignedEmployees']) 
                ? json_decode($fo['assignedEmployees'], true)
                : [];
            $fo['items'] = $this->db
                ->where('factory_order_id', $fo['factory_order_id'])
                ->get('order_items')
                ->result_array();

            $type = $fo['factory_type'];
            if (!isset($factory_types[$type])) {
                $factory_types[$type] = [
                    'factory_order_id' => $fo['factory_order_id'], // first FO id of this type
                    'factory_type' => $type,
                    'factory_status' => $fo['status'],
                    'assignedEmployees' => $fo['assignedEmployees'],
                    'items' => $fo['items']
                ];
            } else {
                // Merge items if multiple FOs of same type
                $factory_types[$type]['items'] = array_merge($factory_types[$type]['items'], $fo['items']);
                // Merge assigned employees
                $factory_types[$type]['assignedEmployees'] = array_values(array_unique(array_merge(
                    $factory_types[$type]['assignedEmployees'], $fo['assignedEmployees']
                )));
            }
        }

        // Push one card per factory type
        if (!empty($factory_types)) {
            foreach ($factory_types as $ft) {
                $result[] = array_merge($o, $ft);
            }
        } else {
            // No factory orders → push a single card
            $result[] = array_merge($o, [
                'factory_order_id' => null,
                'factory_type' => null,
        
                'items' => [],
            ]);
        }
    }

    return $result;
}






 public function get_order($id) {
    // Fetch order details from orders table
    $orderDetails = $this->db->where('order_id', $id)->get('orders')->row();
    if (!$orderDetails) return null;

    // Fetch all factory orders for this order_id
    $factoryOrders = $this->db->where('order_id', $id)->get('factory_orders')->result();

    // Fix assignedEmployees json for each factory_order and fetch items
    foreach ($factoryOrders as &$fo) {
        // Fix old assignedEmployee to assignedEmployees json
        if (!empty($fo->assignedEmployee) && empty($fo->assignedEmployees)) {
            $fo->assignedEmployees = json_encode([$fo->assignedEmployee]);
            $this->db->where('factory_order_id', $fo->factory_order_id)->update('factory_orders', [
                'assignedEmployees' => $fo->assignedEmployees,
                'assignedEmployee'  => null
            ]);
        }
        $fo->assignedEmployees = $fo->assignedEmployees ? json_decode($fo->assignedEmployees) : [];

        // Fetch items depending on factory_type
        if ($fo->factory_type === 'sparkle') {
            $this->db->select("order_items.*, s.name as product_name, 'sparkles' as table_name")
                ->from('order_items')
                ->join('sparkles s', 'order_items.item_id = s.id', 'left')
                ->where('order_items.factory_order_id', $fo->factory_order_id);
            $items = $this->db->get()->result_array();
        } elseif ($fo->factory_type === 'color_match') {
            $this->db->select("order_items.*, c.name as product_name, 'color_matches' as table_name")
                ->from('order_items')
                ->join('color_matches c', 'order_items.item_id = c.id', 'left')
                ->where('order_items.factory_order_id', $fo->factory_order_id);
            $items = $this->db->get()->result_array();
        } else {
            $items = [];
        }
        $fo->items = $items;
    }

    // Attach factory orders to main order object
    $orderDetails->factory_orders = $factoryOrders;

    // Add other order-level properties
    $orderDetails->orderDate = $orderDetails->orderDate ?? null;
    $orderDetails->deliveryDate = $orderDetails->deliveryDate ?? null;

    // Auto-fill delivery date if missing
    if (empty($orderDetails->deliveryDate) && !empty($orderDetails->orderDate)) {
        $delivery = date('Y-m-d', strtotime($orderDetails->orderDate . ' +7 days'));
        $this->db->where('order_id', $orderDetails->order_id)->update('orders', [
            'deliveryDate' => $delivery
        ]);
        $orderDetails->deliveryDate = $delivery;
    }

    // Fetch payments
    $orderDetails->payments = $this->db->where('order_id', $orderDetails->order_id)->get('payments')->result();

    // Load dispatches if Dispatch_model exists
    if ($this->db->table_exists('dispatches')) {
        $this->load->model('Dispatch_model');
        $orderDetails->dispatches = $this->Dispatch_model->get_by_order($orderDetails->order_id);
    } else {
        $orderDetails->dispatches = [];
    }

    return $orderDetails;
}

public function get_pending_amount_orders() {
    return $this->db
        ->where('pendingAmount >', 0)
        ->order_by('pendingAmount', 'DESC')
        ->get('orders')
        ->result_array();
}



public function update_order_amounts($orderId, $data) {
    return $this->db
        ->where('order_id', $orderId)
        ->update('orders', $data);
}




  


public function update_order_delivery_date($orderId, $deliveryDate) {
    return $this->db
        ->where('order_id', $orderId)
        ->update('orders', ['deliveryDate' => $deliveryDate]);
}


 public function update_order_factory($order_id, $factory_type, $data) {
   
    $order = $this->db->get_where('factory_orders', [
        'order_id' => $order_id,
        'factory_type' => $factory_type
    ])->row();

    $oldEmployees = [];
    if ($order && !empty($order->assignedEmployees)) {
        $oldEmployees = json_decode($order->assignedEmployees, true);
    }

    if (isset($data['assignedEmployees']) && is_array($data['assignedEmployees'])) {
        $newEmployees = $data['assignedEmployees'];
        $data['assignedEmployees'] = json_encode($newEmployees);

    }

    return $this->db->where([
        'order_id' => $order_id,
        'factory_type' => $factory_type,
    ])->update('factory_orders', $data);
}



public function get_order_items_by_factory_order_id($factory_order_id) {
    return $this->db
        ->where('factory_order_id', $factory_order_id)
        ->get('order_items')
        ->result();
}

public function delete_order_item($order_item_id) {
    return $this->db->where('id', $order_item_id)->delete('order_items');
}



    public function add_payment($paymentData) {
        return $this->db->insert('payments', $paymentData);
    }


  public function get_upcoming_orders()
{
    $today = date('Y-m-d');
    $next7 = date('Y-m-d', strtotime('+7 days'));

    $this->db->select([
        'orders.*',
        'factory_orders.factory_order_id',
        'factory_orders.factory_type',
        'factory_orders.status AS factory_status',
        'factory_orders.assignedEmployees'
    ]);

    $this->db->from('orders');
    $this->db->join(
        'factory_orders',
        'factory_orders.order_id = orders.order_id',
        'left'
    );


    $this->db->where_not_in('factory_orders.status', [
        'Completed',
        'Dispatched',
        'Fully Dispatched'
    ]);

    $this->db->where('orders.deliveryDate >=', $today);
    $this->db->where('orders.deliveryDate <=', $next7);

    $this->db->order_by("FIELD(orders.priority, 'Urgent', 'Normal')", "", false);
    $this->db->order_by('orders.deliveryDate', 'ASC');

    return $this->db->get()->result();
}





  public function get_orders_assigned_to_employee($email)
{
    $emailJson = json_encode($email);

    $this->db->select('
        orders.*,
        factory_orders.factory_order_id,
        factory_orders.assignedEmployees,
        factory_orders.status as factory_status
    ');
    $this->db->from('orders');
    $this->db->join('factory_orders', 'factory_orders.order_id = orders.order_id');

    $this->db->like('factory_orders.assignedEmployees', $emailJson);

    $this->db->order_by('orders.created_at', 'DESC');
    $this->db->order_by("FIELD(orders.priority, 'Urgent', 'Normal')", "", false);

    $orders = $this->db->get()->result();

    foreach ($orders as $order) {
        $order->assignedEmployees = $order->assignedEmployees
            ? json_decode($order->assignedEmployees, true)
            : [];

        $order->items = $this->get_order_items_with_names($order->factory_order_id);
    }

    return $orders;
}




public function get_order_items_with_names($factory_order_id)
{
    $this->db->select('order_items.*, factory_orders.factory_type');
    $this->db->from('order_items');
    $this->db->join('factory_orders', 'factory_orders.factory_order_id = order_items.factory_order_id');
    $this->db->where('order_items.factory_order_id', $factory_order_id);
    
    $items = $this->db->get()->result();

    foreach ($items as $item) {
        $type = $item->factory_type; // factory_type is now available
        
        if ($type === 'sparkle') {
            $item->product = $this->db
                ->select('name')
                ->from('sparkles')
                ->where('id', $item->item_id)
                ->get()
                ->row();
        } else if ($type === 'color_match') {
            $item->product = $this->db
                ->select('name')
                ->from('color_matches')
                ->where('id', $item->item_id)
                ->get()
                ->row();
        }

        $item->product_name = $item->product->name ?? "Unknown Item";
    }

    return $items;
}

    
public function update_dispatch_permission($order_id, $status)
{
    return $this->db->where('factory_order_id', $order_id)
                    ->update('factory_orders', ['dispatch_permission' => $status]);
}

 public function get_orders_with_requested_dispatch() {
    $this->db->select('o.*');
    $this->db->from('orders o');
    $this->db->join('factory_orders fo', 'o.order_id = fo.order_id');
    $this->db->where('fo.dispatch_permission', 'Requested');
    $this->db->group_by('o.order_id');

    $orders = $this->db->get()->result_array();

    foreach ($orders as &$order) {
        // Get sparkle factory orders with items
        $sparkleOrders = $this->get_factory_orders_with_items($order['order_id'], 'sparkle');
        // Get color_match factory orders with items
        $colorMatchOrders = $this->get_factory_orders_with_items($order['order_id'], 'color_match');

        // Combine results
        $order['factory_orders'] = array_merge($sparkleOrders, $colorMatchOrders);
    }

    return $orders;
}


public function get_dispatchable_orders()
{
    $this->db->select("*");
    $this->db->from("orders");
    $this->db->where("dispatch_permission", "Approved");
    $this->db->order_by("id", "DESC");

    $orders = $this->db->get()->result();

    foreach ($orders as $o) {
        $o->items = $this->db
            ->where("order_id", $o->id)
            ->get("order_items")
            ->result();
    }

    return $orders;
}

 public function get_order_by_id($id) {
    $order = $this->db->where('id', $id)->get('orders')->row();
    if (!$order) return null;

  
$this->db->select("order_items.*, s.name, 'sparkles' as table_name")
     ->from('order_items')
     ->join('sparkles s', 'order_items.item_id = s.id', 'left')
     ->where('order_items.order_id', $id)
     ->where('order_items.type', 'sparkle');
$sparkle_items = $this->db->get()->result_array();

$this->db->select("order_items.*, c.name, 'color_matches' as table_name")
     ->from('order_items')
     ->join('color_matches c', 'order_items.item_id = c.id', 'left')
     ->where('order_items.order_id', $id)
     ->where('order_items.type', 'color_match');
$color_match_items = $this->db->get()->result_array();


// Merge the two arrays
$items = array_merge($sparkle_items, $color_match_items);
$order->items = $items;


    // Fetch payments
    $order->payments = $this->db->where('order_id', $id)->get('payments')->result();

    // Fetch dispatches if exists
    if ($this->db->table_exists('dispatches')) {
        $this->load->model('Dispatch_model');
        $order->dispatches = $this->Dispatch_model->get_by_order($id);
    } else {
        $order->dispatches = [];
    }

    return $order;  // Important!
}


public function get_order_items_by_order_id($order_id) {
    $this->db->select("
        order_items.*,
        factory_orders.factory_type,
        CASE
            WHEN factory_orders.factory_type = 'sparkle' THEN sparkles.name
            WHEN factory_orders.factory_type = 'color_match' THEN color_matches.name
            ELSE 'Unknown'
        END as product_name
    ");
    $this->db->from('order_items');
    $this->db->join('factory_orders', 'order_items.factory_order_id = factory_orders.factory_order_id');
    $this->db->join('sparkles', 'factory_orders.factory_type = "sparkle" AND order_items.item_id = sparkles.id', 'left');
    $this->db->join('color_matches', 'factory_orders.factory_type = "color_match" AND order_items.item_id = color_matches.id', 'left');
    $this->db->where('factory_orders.order_id', $order_id);

    return $this->db->get()->result_array();
}

/**
 * PERFORMANCE OPTIMIZED METHODS
 * These methods use JOINs and eager loading to avoid N+1 query problems
 */

/**
 * Get all orders with factory orders and items using JOINs (optimized)
 * Replaces: get_orders() + get_factory_orders_with_items() loop
 * Query count: 1 query instead of 1 + (N*3) queries
 */
public function get_orders_optimized($dispatch_permission = null) {
    // Get all orders
    $this->db->from('orders');
    $this->db->order_by('order_id', 'DESC');
    
    if ($dispatch_permission === 'Requested') {
        $this->db->join('factory_orders', 'orders.order_id = factory_orders.order_id');
        $this->db->where('factory_orders.dispatch_permission', 'Requested');
        $this->db->group_by('orders.order_id');
    }
    
    $orders = $this->db->get()->result_array();
    
    if (empty($orders)) {
        return [];
    }
    
    // Get all order IDs for batch query
    $order_ids = array_column($orders, 'order_id');
    
    // Batch fetch all factory orders for these orders
    $this->db->from('factory_orders');
    $this->db->where_in('order_id', $order_ids);
    $factory_orders = $this->db->get()->result_array();
    
    // Group factory orders by order_id
    $factory_orders_by_order = [];
    foreach ($factory_orders as $fo) {
        $order_id = $fo['order_id'];
        if (!isset($factory_orders_by_order[$order_id])) {
            $factory_orders_by_order[$order_id] = [];
        }
        $fo['assignedEmployees'] = !empty($fo['assignedEmployees']) 
            ? json_decode($fo['assignedEmployees'], true) 
            : [];
        $factory_orders_by_order[$order_id][] = $fo;
    }
    
    // Get all factory order IDs for batch item query
    $factory_order_ids = array_column($factory_orders, 'factory_order_id');
    
    // Batch fetch all order items
    $all_items = [];
    if (!empty($factory_order_ids)) {
        $this->db->from('order_items');
        $this->db->where_in('factory_order_id', $factory_order_ids);
        $items = $this->db->get()->result_array();
        
        // Group items by factory_order_id
        foreach ($items as $item) {
            $fo_id = $item['factory_order_id'];
            if (!isset($all_items[$fo_id])) {
                $all_items[$fo_id] = [];
            }
            $all_items[$fo_id][] = $item;
        }
    }
    
    // Batch fetch all payments
    $this->db->from('payments');
    $this->db->where_in('order_id', $order_ids);
    $all_payments = $this->db->get()->result_array();
    
    // Group payments by order_id
    $payments_by_order = [];
    foreach ($all_payments as $payment) {
        $order_id = $payment['order_id'];
        if (!isset($payments_by_order[$order_id])) {
            $payments_by_order[$order_id] = [];
        }
        $payments_by_order[$order_id][] = $payment;
    }
    
    // Now assemble the result - no more queries needed
    $result = [];
    foreach ($orders as &$order) {
        $order_id = $order['order_id'];
        
        // Decode assignedEmployees at order level
        $order['assignedEmployees'] = !empty($order['assignedEmployees'])
            ? json_decode($order['assignedEmployees'], true)
            : [];
        
        // Auto-fill delivery date (+7 days) if missing
        if (empty($order['deliveryDate']) && !empty($order['orderDate'])) {
            $delivery = date('Y-m-d', strtotime($order['orderDate'] . ' +7 days'));
            $this->db->where('order_id', $order_id)->update('orders', [
                'deliveryDate' => $delivery
            ]);
            $order['deliveryDate'] = $delivery;
        }
        
        // Attach payments
        $order['payments'] = $payments_by_order[$order_id] ?? [];
        
        // Get factory orders for this order
        $order_factory_orders = $factory_orders_by_order[$order_id] ?? [];
        
        // Check if all factories completed
        $allCompleted = !empty($order_factory_orders);
        foreach ($order_factory_orders as $fo) {
            if ($fo['status'] !== 'Completed') {
                $allCompleted = false;
                break;
            }
        }
        $order['all_factories_completed'] = $allCompleted;
        
        // Group factory orders by type and attach items
        $factory_types = [];
        foreach ($order_factory_orders as $fo) {
            $fo['items'] = $all_items[$fo['factory_order_id']] ?? [];
            
            $type = $fo['factory_type'];
            if (!isset($factory_types[$type])) {
                $factory_types[$type] = [
                    'factory_order_id' => $fo['factory_order_id'],
                    'factory_type' => $type,
                    'factory_status' => $fo['status'],
                    'assignedEmployees' => $fo['assignedEmployees'],
                    'items' => $fo['items']
                ];
            } else {
                // Merge items if multiple FOs of same type
                $factory_types[$type]['items'] = array_merge($factory_types[$type]['items'], $fo['items']);
                $factory_types[$type]['assignedEmployees'] = array_values(array_unique(array_merge(
                    $factory_types[$type]['assignedEmployees'], $fo['assignedEmployees']
                )));
            }
        }
        
        // Push one card per factory type
        if (!empty($factory_types)) {
            foreach ($factory_types as $ft) {
                $result[] = array_merge($order, $ft);
            }
        } else {
            $result[] = array_merge($order, [
                'factory_order_id' => null,
                'factory_type' => null,
                'items' => [],
            ]);
        }
    }
    
    return $result;
}

/**
 * Get single order with all related data (optimized)
 * Replaces: get_order() with multiple queries in loop
 */
public function get_order_optimized($id) {
    // Fetch order details
    $order = $this->db->where('order_id', $id)->get('orders')->row();
    if (!$order) return null;
    
    // Fetch all factory orders in single query
    $factory_orders = $this->db->where('order_id', $id)->get('factory_orders')->result();
    
    if (!empty($factory_orders)) {
        $factory_order_ids = array_column((array)$factory_orders, 'factory_order_id');
        
        // Batch fetch all order items
        $this->db->where_in('factory_order_id', $factory_order_ids);
        $all_items = $this->db->get('order_items')->result_array();
        
        // Group items by factory_order_id
        $items_by_fo = [];
        foreach ($all_items as $item) {
            $fo_id = $item['factory_order_id'];
            if (!isset($items_by_fo[$fo_id])) {
                $items_by_fo[$fo_id] = [];
            }
            $items_by_fo[$fo_id][] = $item;
        }
        
        // Process each factory order with items
        foreach ($factory_orders as &$fo) {
            // Fix old assignedEmployee to assignedEmployees json
            if (!empty($fo->assignedEmployee) && empty($fo->assignedEmployees)) {
                $fo->assignedEmployees = json_encode([$fo->assignedEmployee]);
                $this->db->where('factory_order_id', $fo->factory_order_id)->update('factory_orders', [
                    'assignedEmployees' => $fo->assignedEmployees,
                    'assignedEmployee'  => null
                ]);
            }
            $fo->assignedEmployees = $fo->assignedEmployees ? json_decode($fo->assignedEmployees) : [];
            
            // Attach pre-fetched items
            $fo->items = $items_by_fo[$fo->factory_order_id] ?? [];
        }
    }
    
    $order->factory_orders = $factory_orders;
    
    // Auto-fill delivery date if missing
    if (empty($order->deliveryDate) && !empty($order->orderDate)) {
        $delivery = date('Y-m-d', strtotime($order->orderDate . ' +7 days'));
        $this->db->where('order_id', $order->order_id)->update('orders', [
            'deliveryDate' => $delivery
        ]);
        $order->deliveryDate = $delivery;
    }
    
    // Fetch payments
    $order->payments = $this->db->where('order_id', $id)->get('payments')->result();
    
    // Load dispatches if table exists
    if ($this->db->table_exists('dispatches')) {
        $this->load->model('Dispatch_model');
        $order->dispatches = $this->Dispatch_model->get_by_order($id);
    } else {
        $order->dispatches = [];
    }
    
    return $order;
}

/**
 * Get order items with product names using JOIN (optimized)
 * Replaces: get_order_items_with_names() with N+1 queries
 */
public function get_order_items_with_names_optimized($factory_order_id) {
    // First get factory_type
    $fo = $this->db->select('factory_type')
        ->where('factory_order_id', $factory_order_id)
        ->get('factory_orders')
        ->row();
    
    if (!$fo) return [];
    
    // Use JOIN based on factory_type
    if ($fo->factory_type === 'sparkle') {
        $this->db->select('order_items.*, sparkles.name as product_name');
        $this->db->from('order_items');
        $this->db->join('sparkles', 'order_items.item_id = sparkles.id', 'left');
    } elseif ($fo->factory_type === 'color_match') {
        $this->db->select('order_items.*, color_matches.name as product_name');
        $this->db->from('order_items');
        $this->db->join('color_matches', 'order_items.item_id = color_matches.id', 'left');
    } else {
        return [];
    }
    
    $this->db->where('order_items.factory_order_id', $factory_order_id);
    return $this->db->get()->result();
}

/**
 * Get orders assigned to employee with all data (optimized)
 * Replaces: get_orders_assigned_to_employee() + get_order_items_with_names() loop
 */
public function get_orders_assigned_to_employee_optimized($email) {
    $emailJson = json_encode($email);
    
    $this->db->select([
        'orders.*',
        'factory_orders.factory_order_id',
        'factory_orders.assignedEmployees',
        'factory_orders.status as factory_status'
    ]);
    $this->db->from('orders');
    $this->db->join('factory_orders', 'factory_orders.order_id = orders.order_id');
    $this->db->like('factory_orders.assignedEmployees', $emailJson);
    $this->db->order_by('orders.created_at', 'DESC');
    $this->db->order_by("FIELD(orders.priority, 'Urgent', 'Normal')", '', false);
    
    $orders = $this->db->get()->result();
    
    if (empty($orders)) {
        return [];
    }
    
    // Get all factory order IDs
    $factory_order_ids = array_values(array_filter(array_column((array) $orders, 'factory_order_id')));
    
    if (empty($factory_order_ids)) {
        return $orders;
    }
    
    // Batch fetch all order items
    $this->db->where_in('factory_order_id', $factory_order_ids);
    $all_items = $this->db->get('order_items')->result_array();
    
    // Get factory types for each factory_order_id
    $this->db->where_in('factory_order_id', $factory_order_ids);
    $factory_info = $this->db->get('factory_orders')->result();
    $factory_types = [];
    foreach ($factory_info as $fo) {
        $factory_types[$fo->factory_order_id] = $fo->factory_type;
    }
    
    // Group items by factory_order_id and collect item IDs
    $items_by_fo = [];
    $sparkle_ids = [];
    $color_match_ids = [];
    
    foreach ($all_items as $item) {
        $fo_id = $item['factory_order_id'];
        $type = $factory_types[$fo_id] ?? '';
        
        if (!isset($items_by_fo[$fo_id])) {
            $items_by_fo[$fo_id] = [];
        }
        
        // Collect item IDs for batch product name lookup
        if ($type === 'sparkle') {
            $sparkle_ids[] = $item['item_id'];
        } elseif ($type === 'color_match') {
            $color_match_ids[] = $item['item_id'];
        }
        
        $items_by_fo[$fo_id][] = $item;
    }
    
    // Batch fetch product names
    $product_names = [];
    
    if (!empty($sparkle_ids)) {
        $this->db->where_in('id', array_unique($sparkle_ids));
        $sparkles = $this->db->get('sparkles')->result();
        foreach ($sparkles as $s) {
            $product_names['sparkle'][$s->id] = $s->name;
        }
    }
    
    if (!empty($color_match_ids)) {
        $this->db->where_in('id', array_unique($color_match_ids));
        $color_matches = $this->db->get('color_matches')->result();
        foreach ($color_matches as $c) {
            $product_names['color_match'][$c->id] = $c->name;
        }
    }
    
    // Attach items with product names to orders
    foreach ($orders as $order) {
        $fo_id = $order->factory_order_id;
        $type = $factory_types[$fo_id] ?? '';
        
        $order->assignedEmployees = $order->assignedEmployees 
            ? json_decode($order->assignedEmployees, true) 
            : [];
        
        $order->items = [];
        if (isset($items_by_fo[$fo_id])) {
            foreach ($items_by_fo[$fo_id] as &$item) {
                $item['product_name'] = $product_names[$type][$item['item_id']] ?? 'Unknown Item';
            }
            $order->items = $items_by_fo[$fo_id];
        }
    }
    
    return $orders;
}

/**
 * Get all orders with factory orders and items (cached version)
 * Uses CI's native cache if available
 */
public function get_orders_cached($dispatch_permission = null, $cache_ttl = 300) {
    $cache_key = 'orders_' . ($dispatch_permission ?? 'all');
    
    // Try to get from cache
    $CI =& get_instance();
    if (method_exists($CI->cache, 'get') && $cached = $CI->cache->get($cache_key)) {
        return $cached;
    }
    
    // Get fresh data
    $result = $this->get_orders_optimized($dispatch_permission);
    
    // Save to cache if cache is available
    if (method_exists($CI->cache, 'save')) {
        $CI->cache->save($cache_key, $result, $cache_ttl);
    }
    
    return $result;
}

/**
 * Clear orders cache (call after any order modification)
 */
public function clear_orders_cache() {
    $CI =& get_instance();
    if (method_exists($CI->cache, 'delete')) {
        $CI->cache->delete('orders_all');
        $CI->cache->delete('orders_Requested');
    }
}


}
