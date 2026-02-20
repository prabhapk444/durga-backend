<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Dispatch_model extends CI_Model {

    public function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->model('Transport_model');

    }

   public function get_by_order($factory_order_id)
{
    return $this->db
        ->where('factory_order_id', $factory_order_id)
        ->get('dispatches')
        ->result();
}

// private function get_new_batch_id($factory_order_id)
// {
//     $row = $this->db
//         ->select_max('transport_batch_number')  // This returns max transport_batch_number as transport_batch_number
//         ->where('factory_order_id', $factory_order_id)
//         ->get('dispatches')
//         ->row();

//     return ($row && $row->transport_batch_number)
//         ? $row->transport_batch_number + 1
//         : 1;
// }


private function get_today_batch_id($factory_order_id)
{
    $today = date('Y-m-d');

    $row = $this->db
        ->select('transport_batch_number')
        ->where('factory_order_id', $factory_order_id)
        ->where('dispatch_date >=', $today.' 00:00:00')
        ->where('dispatch_date <=', $today.' 23:59:59')
        ->order_by('transport_batch_number', 'DESC')
        ->limit(1)
        ->get('dispatches')
        ->row();

    if ($row) {
        return $row->transport_batch_number;
    }

    $last = $this->db
        ->select_max('transport_batch_number')
        ->where('factory_order_id', $factory_order_id)
        ->get('dispatches')
        ->row();

    return ($last && $last->transport_batch_number)
        ? $last->transport_batch_number + 1
        : 1;
}



 public function create_dispatch_request($factory_order_id, $items, $user_id) {
    $this->db->trans_start();

       $batch_id = $this->get_today_batch_id($factory_order_id);

    foreach ($items as $item) {
        $data = [
            'factory_order_id' => $factory_order_id,
            'item_id' => $item['item_id'],
            'box' => $item['box'] ?? 0,
            'bundle' => $item['bundle'] ?? 0,
            'bigBox' => $item['bigBox'] ?? 0,
            'transport_batch_number' => $batch_id,
            'status' => 'pending',
            'requested_by' => $user_id,
            'dispatch_date' => date('Y-m-d H:i:s')
        ];
        $this->db->insert('dispatches', $data);
        $dispatch_id = $this->db->insert_id();

        // Add history
        $this->add_history($dispatch_id, $factory_order_id, $item, 'created', $user_id);
    }

    $this->db->trans_complete();
    return $this->db->trans_status();
}
    

   
    /**
     * Create dispatch directly (by admin - auto-approved)
     */
    public function create_dispatch_direct($factory_order_id, $items, $admin_id) {
    $this->db->trans_start();

     $batch_id = $this->get_today_batch_id($factory_order_id);

    foreach ($items as $item) {
        $data = [
            'factory_order_id' => $factory_order_id,
            'item_id' => $item['item_id'],
            'box' => $item['box'] ?? 0,
            'bundle' => $item['bundle'] ?? 0,
            'transport_batch_number' => $batch_id,
            'bigBox' => $item['bigBox'] ?? 0,
            'status' => 'approved',
            'requested_by' => $admin_id,
            'approved_by' => $admin_id,
            'dispatch_date' => date('Y-m-d H:i:s'),
            'approved_at' => date('Y-m-d H:i:s')
        ];
        $this->db->insert('dispatches', $data);
        $dispatch_id = $this->db->insert_id();

        // Add history
        $this->add_history($dispatch_id, $factory_order_id, $item, 'created', $admin_id);
        $this->add_history($dispatch_id, $factory_order_id, $item, 'approved', $admin_id);

        // Reduce stock immediately
        $factory = $this->db
            ->where('factory_order_id', $factory_order_id)
            ->get('factory_orders')
            ->row();

        if ($factory && $factory->factory_type === 'sparkle') {
            $this->reduce_sparkles_stock(
                $item['item_id'],
                $item['box'] ?? 0,
                $item['bundle'] ?? 0
            );
        }elseif ($factory && $factory->factory_type === 'color_match') {
    $this->reduce_color_matches_stock(
        $item['item_id'],  
        $item['bundle'] ?? 0, 
        $item['bigBox'] ?? 0
    );
}

    }

    

    $this->db->trans_complete();
    return $this->db->trans_status();
}


  public function approve_dispatches($dispatches, $admin_id) {
    $this->db->trans_start();

    foreach ($dispatches as $d) {

        // ✅ UPDATE quantities from admin
        $this->db->where('id', $d['id'])->update('dispatches', [
            'bundle' => $d['bundle'],
            'box' => $d['box'],
            'bigBox' => $d['bigBox'],
        ]);

        // get updated row
        $dispatch = $this->db->where('id', $d['id'])->get('dispatches')->row_array();

        // approve
        $this->db->where('id', $d['id'])->update('dispatches', [
            'status' => 'approved',
            'approved_by' => $admin_id,
            'approved_at' => date('Y-m-d H:i:s')
        ]);

        // factory type
        $factory = $this->db
            ->where('factory_order_id', $dispatch['factory_order_id'])
            ->get('factory_orders')
            ->row();

        // stock reduce
        if ($factory->factory_type === 'sparkle') {
            $this->reduce_sparkles_stock(
                $dispatch['item_id'],
                $dispatch['box'],
                $dispatch['bundle']
            );
        } else {
            $this->reduce_color_matches_stock(
                $dispatch['item_id'],
                $dispatch['bundle'],
                $dispatch['bigBox']
            );
        }

        // history
        $this->add_history(
            $dispatch['id'],
            $dispatch['factory_order_id'],
            [
                'item_id' => $dispatch['item_id'],
                'box' => $dispatch['box'],
                'bundle' => $dispatch['bundle'],
                'bigBox' => $dispatch['bigBox']
            ],
            'approved',
            $admin_id
        );
    }

    $this->db->trans_complete();
    return $this->db->trans_status();
}


public function reduce_sparkles_stock($item_id, $box, $bundle) {
    $item = $this->db->where('id', $item_id)->get('sparkles')->row();
    if (!$item) {
        return ['success' => false, 'message' => "Item $item_id not found"];
    }

    $this->db->set('box', "GREATEST(box - " . (int)$box . ", 0)", false);
    $this->db->set('bundle', "GREATEST(bundle - " . (int)$bundle . ", 0)", false);
    $this->db->where('id', $item_id);
    $this->db->update('sparkles');

    if ($this->db->affected_rows() === 0) {
        return ['success' => false, 'message' => "Stock NOT reduced"];
    }

    return ['success' => true];
}



public function reduce_color_matches_stock($item_id, $bundle, $bigBox)
{
   
    $item = $this->db->where('id', $item_id)->get('color_matches')->row();
    if (!$item) {
        return ['success' => false, 'message' => "Item not found"];
    }


    $config = $this->db
        ->where('product_name', $item->name)
        ->get('product_configs')
        ->row();

    if (!$config) {
        return ['success' => false, 'message' => "Product config not found"];
    }

  
    $newBigBox = max($item->bigBox - (int)$bigBox, 0);
    $newBundle = max($item->bundle - (int)$bundle, 0);

   
    $newSmallBox = $newBigBox * $config->small_per_big_box;

   
    $this->db->where('id', $item_id)->update('color_matches', [
        'bigBox'   => $newBigBox,
        'bundle'   => $newBundle,
        'smallBox' => $newSmallBox,
        'updated_at' => date('Y-m-d H:i:s')
    ]);

    if ($this->db->affected_rows() > 0) {
        return ['success' => true, 'message' => "Stock reduced successfully"];
    }

    return ['success' => false, 'message' => "No stock change"];
}

    /**
     * Reject specific dispatch entries
     */
    public function reject_dispatches($dispatch_ids, $admin_id, $reason = null) {
        $this->db->trans_start();

        // Get dispatch details before updating
        $dispatches = $this->db->where_in('id', $dispatch_ids)->get('dispatches')->result_array();

        $this->db->where_in('id', $dispatch_ids);
        $this->db->update('dispatches', [
            'status' => 'rejected',
            'rejected_by' => $admin_id,
            'rejected_at' => date('Y-m-d H:i:s'),
            'rejection_reason' => $reason
        ]);

        // Add to history
        foreach ($dispatches as $dispatch) {
            $this->add_history(
                $dispatch['id'],
                $dispatch['factory_order_id'],
                [
                    'item_id' => $dispatch['item_id'],
                    'box' => $dispatch['box'],
                    'bundle' => $dispatch['bundle'],
                    'bigBox' => $dispatch['bigBox']
                ],
                'rejected',
                $admin_id,
                $reason
            );
        }

        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    /**
     * Add entry to dispatch history
     */
    private function add_history($dispatch_id, $factory_order_id, $item, $action, $user_id, $notes = null) {
        $history_data = [
            'dispatch_id' => $dispatch_id,
            'factory_order_id' => $factory_order_id,
            'item_id' => $item['item_id'],
            'box' => $item['box'] ?? 0,
            'bundle' => $item['bundle'] ?? 0,
            'bigBox' => $item['bigBox'] ?? 0,
            'action' => $action,
            'action_by' => $user_id,
            'created_at' => date('Y-m-d H:i:s')
        ];
        $this->db->insert('dispatch_history', $history_data);
    }
    /**
     * Get dispatches for a factory order with user details

 * Get dispatches by factory order with item name
 */
public function get_dispatches_by_factory_order($factory_order_id) {

    $this->db->select('
        d.*,
        fo.factory_type,
        req.username as requested_by_name,
        app.username as approved_by_name,
        rej.username as rejected_by_name,
        COALESCE(si.name, cmi.name) as name
    ');

    $this->db->from('dispatches d');

    // Factory order
    $this->db->join(
        'factory_orders fo',
        'd.factory_order_id = fo.factory_order_id',
        'left'
    );

    // Item tables
    $this->db->join(
        'sparkles si',
        'si.id = d.item_id AND fo.factory_type = "sparkle"',
        'left'
    );
    $this->db->join(
        'color_matches cmi',
        'cmi.id = d.item_id AND fo.factory_type = "color_match"',
        'left'
    );

    // Users
    $this->db->join('users req', 'd.requested_by = req.id', 'left');
    $this->db->join('users app', 'd.approved_by = app.id', 'left');
    $this->db->join('users rej', 'd.rejected_by = rej.id', 'left');

    $this->db->where('d.factory_order_id', $factory_order_id);
    $this->db->order_by('d.dispatch_date', 'DESC');

    return $this->db->get()->result_array();
}

    /**
     * Get dispatch history for a factory order
     */
    public function get_dispatch_history($factory_order_id) {
        $this->db->select('dh.*, u.username as action_by_name, u.role as action_by_role');
        $this->db->from('dispatch_history dh');
        $this->db->join('users u', 'dh.action_by = u.id', 'left');
        $this->db->where('dh.factory_order_id', $factory_order_id);
        $this->db->order_by('dh.created_at', 'DESC');
        return $this->db->get()->result_array();
    }

    /**
     * Get full dispatch history with item names
     */
    public function get_full_dispatch_history($factory_order_id) {
        $history = $this->get_dispatch_history($factory_order_id);
        
        // Group by dispatch_id for better display
        $grouped = [];
        foreach ($history as $entry) {
            $dispatch_id = $entry['dispatch_id'];
            if (!isset($grouped[$dispatch_id])) {
                $grouped[$dispatch_id] = [
                    'dispatch_id' => $dispatch_id,
                    'items' => [],
                    'timeline' => []
                ];
            }
            $grouped[$dispatch_id]['timeline'][] = $entry;
        }

        return array_values($grouped);
    }

    /**
     * Get pending dispatch requests (for admin)
     */
    public function get_pending_dispatches() {
    $this->db->select("
        d.id            AS dispatch_id,
        d.factory_order_id,
        d.item_id,
        d.box,
        d.bundle,
        d.bigBox,
        d.status,
        d.dispatch_date,
    

        fo.order_id     AS order_id,
        fo.factory_type,

        o.customerName,
        o.deliveryDate,
        o.city,

        u.username      AS requested_by_name
    ");
    $this->db->from('dispatches d');
    $this->db->join('factory_orders fo', 'd.factory_order_id = fo.factory_order_id');
    $this->db->join('orders o', 'fo.order_id = o.order_id');
    $this->db->join('users u', 'd.requested_by = u.id', 'left');
    $this->db->where('d.status', 'pending');
    $this->db->order_by('d.dispatch_date', 'DESC');

    return $this->db->get()->result_array();
}


public function restore_dispatched_items($factory_order_id, $item_ids, $user_id)
{
    $this->db->trans_start();

    // Get factory type
    $factory = $this->db
        ->where('factory_order_id', $factory_order_id)
        ->get('factory_orders')
        ->row();

    if (!$factory) {
        $this->db->trans_rollback();
        return false;
    }

    // Get approved dispatches for selected items
    $dispatches = $this->db
        ->where('factory_order_id', $factory_order_id)
        ->where_in('item_id', $item_ids)
        ->where('status', 'approved')
        ->get('dispatches')
        ->result_array();

    foreach ($dispatches as $dispatch) {

        /**  RESTORE STOCK **/
        if ($factory->factory_type === 'sparkle') {
            $this->restore_sparkles_stock(
                $dispatch['item_id'],
                $dispatch['box'],
                $dispatch['bundle']
            );
        }

        if ($factory->factory_type === 'color_match') {
            $this->restore_color_matches_stock(
                $dispatch['item_id'],
                $dispatch['bundle'],
                $dispatch['bigBox']
            );
        }

        /**  DELETE HISTORY **/
        $this->db->where('dispatch_id', $dispatch['id'])
                 ->delete('dispatch_history');

        /**  DELETE TRANSPORT DELIVERY RECORD **/
        if (!empty($dispatch['transport_batch_number'])) {
            $this->db->where('batch_number', $dispatch['transport_batch_number'])
                     ->delete('transport_deliveries');
        }

        /**  DELETE DISPATCH **/
        $this->db->where('id', $dispatch['id'])
                 ->delete('dispatches');
    }

    $this->db->trans_complete();
    return $this->db->trans_status();
}


public function restore_sparkles_stock($item_id, $box, $bundle)
{
    $this->db->set('box', "box + " . (int)$box, false);
    $this->db->set('bundle', "bundle + " . (int)$bundle, false);
    $this->db->where('id', $item_id);
    $this->db->update('sparkles');
}

public function restore_color_matches_stock($item_id, $bundle, $bigBox)
{
    $item = $this->db->where('id', $item_id)->get('color_matches')->row();
    if (!$item) return;

    $config = $this->db
        ->where('product_name', $item->name)
        ->get('product_configs')
        ->row();

    if (!$config) return;

    $newBigBox   = $item->bigBox + (int)$bigBox;
    $newBundle   = $item->bundle + (int)$bundle;
    $newSmallBox = $newBigBox * $config->small_per_big_box;

    $this->db->where('id', $item_id)->update('color_matches', [
        'bigBox'   => $newBigBox,
        'bundle'   => $newBundle,
        'smallBox' => $newSmallBox,
        'updated_at' => date('Y-m-d H:i:s')
    ]);
}


    /**
     * Get approved dispatches for a factory order
     */
    public function get_approved_dispatches($factory_order_id) {
        $this->db->select('d.*, u.username as approved_by_name');
        $this->db->from('dispatches d');
        $this->db->join('users u', 'd.approved_by = u.id', 'left');
        $this->db->where('d.factory_order_id', $factory_order_id);
        $this->db->where('d.status', 'approved');
        $this->db->order_by('d.approved_at', 'DESC');
        return $this->db->get()->result_array();
    }

    /**
     * Calculate remaining quantities
     */
    public function get_remaining_quantities($factory_order_id) {
        $order_items = $this->db
            ->where('factory_order_id', $factory_order_id)
            ->get('order_items')
            ->result_array();

        $dispatched = $this->db
            ->select('item_id, SUM(box) as total_box, SUM(bundle) as total_bundle, SUM(bigBox) as total_bigBox')
            ->where('factory_order_id', $factory_order_id)
            ->where('status', 'approved')
            ->group_by('item_id')
            ->get('dispatches')
            ->result_array();

        $dispatched_map = [];
        foreach ($dispatched as $d) {
            $dispatched_map[$d['item_id']] = $d;
        }

        $remaining = [];
        foreach ($order_items as $item) {
            $dispatched_qty = $dispatched_map[$item['item_id']] ?? [
                'total_box' => 0,
                'total_bundle' => 0,
                'total_bigBox' => 0
            ];

            $remaining[] = [
                'item_id' => $item['item_id'],
                'ordered_box' => (int)$item['box'],
                'ordered_bundle' => (int)$item['bundle'],
                'ordered_bigBox' => (int)$item['bigBox'],
                'dispatched_box' => (int)$dispatched_qty['total_box'],
                'dispatched_bundle' => (int)$dispatched_qty['total_bundle'],
                'dispatched_bigBox' => (int)$dispatched_qty['total_bigBox'],
                'remaining_box' => (int)$item['box'] - (int)$dispatched_qty['total_box'],
                'remaining_bundle' => (int)$item['bundle'] - (int)$dispatched_qty['total_bundle'],
                'remaining_bigBox' => (int)$item['bigBox'] - (int)$dispatched_qty['total_bigBox']
            ];
        }

        return $remaining;
    }


    

    public function get_dispatches_by_status($status) {

    $this->db->select('
        d.id,
        d.factory_order_id,
        d.status,
        d.dispatch_date,
        d.approved_at,

        fo.order_id,
        fo.factory_type,

        o.customerName,
        o.deliveryDate,
        o.city,

        req.username AS requested_by_name,
        app.username AS approved_by_name
    ');

    $this->db->from('dispatches d');
    $this->db->join('factory_orders fo', 'fo.factory_order_id = d.factory_order_id');
    $this->db->join('orders o', 'o.order_id = fo.order_id');

    // requester
    $this->db->join('users req', 'req.id = d.requested_by', 'left');
    // approver (ADMIN)
    $this->db->join('users app', 'app.id = d.approved_by', 'left');

    $this->db->where('d.status', $status);
    $this->db->order_by('d.dispatch_date', 'DESC');

    return $this->db->get()->result_array();
}

public function get_approved_dispatches_by_factory($factory_id) {
    // Map factory_id to factory_type
    $factoryTypeMap = [
        1 => 'sparkle',
        2 => 'color_match',
        // add more if needed
    ];

    if (!isset($factoryTypeMap[$factory_id])) {
        // Unknown factory_id - return empty or error
        return [];
    }

    $factory_type = $factoryTypeMap[$factory_id];

    $this->db->select('
        d.id,
        d.factory_order_id,
        d.status,
        d.dispatch_date,
        d.approved_at,
        fo.order_id,
        fo.factory_type,
        o.customerName,
        o.deliveryDate,
        o.city,
        req.username AS requested_by_name,
        app.username AS approved_by_name
    ');
    $this->db->from('dispatches d');
    $this->db->join('factory_orders fo', 'fo.factory_order_id = d.factory_order_id');
    $this->db->join('orders o', 'o.order_id = fo.order_id');
    $this->db->join('users req', 'req.id = d.requested_by', 'left');
    $this->db->join('users app', 'app.id = d.approved_by', 'left');

    $this->db->where('d.status', 'approved');
    $this->db->where('fo.factory_type', $factory_type);

    $this->db->order_by('d.approved_at', 'DESC');

    return $this->db->get()->result_array();
}






}