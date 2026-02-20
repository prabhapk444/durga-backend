<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Transport_model extends CI_Model {

    public function __construct() {
        parent::__construct();
        $this->load->database();
    }

    /**
     * Get orders assigned to a transport officer - Shows ALL BATCHES
     * FIXED: Returns all batches including empty ones using COALESCE
     */
  public function get_officer_orders($officer_id, $date = null) {

    $sql = "
        SELECT 
            td.id as delivery_id,
            td.order_id,
            td.batch_number,
            td.dispatch_date,
            td.status as delivery_status,
            td.signed_pdf,
            td.generated_at,
            td.delivered_at,
            td.transport_officer_id,
            o.customerName,
            o.mobile,
            o.city,
            o.transport_name,
            o.deliveryDate,
            o.ref_no,
            o.paymentMode,
            o.totalAmount,
            o.pendingAmount,
            o.advanceAmount,
            o.priority,
            o.description,
            o.orderDate,
            COALESCE(
                (
                    SELECT COUNT(DISTINCT d.id)
                    FROM dispatches d
                    JOIN factory_orders fo 
                        ON d.factory_order_id = fo.factory_order_id
                    WHERE fo.order_id = td.order_id
                      AND d.transport_batch_number = td.batch_number
                      AND d.status = 'approved'
                ), 
                0
            ) as item_count
        FROM transport_deliveries td
        JOIN orders o ON o.order_id = td.order_id
        WHERE td.transport_officer_id = ?
    ";

    $params = [$officer_id];

    
    if (!empty($date)) {
        $sql .= " AND DATE(td.dispatch_date) = ?";
        $params[] = $date;
    }

    $sql .= " ORDER BY td.id DESC, td.dispatch_date DESC";

    return $this->db->query($sql, $params)->result_array();
}


    /**
     * AUTO SYNC - Runs automatically when assigning officer
     * Creates missing transport_deliveries records for orphaned dispatches
     * FIXED: Uses officer from existing batch of same order
     */
    private function auto_sync_batch_numbers($order_id = null) {
        $sql = "
            SELECT DISTINCT 
                d.transport_batch_number,
                fo.order_id,
                d.id as sample_dispatch_id
            FROM dispatches d
            JOIN factory_orders fo ON d.factory_order_id = fo.factory_order_id
            WHERE d.transport_batch_number IS NOT NULL
            AND d.status = 'approved'
            AND NOT EXISTS (
                SELECT 1 FROM transport_deliveries td
                WHERE td.order_id = fo.order_id
                AND td.batch_number = d.transport_batch_number
            )
        ";

        if ($order_id) {
            $sql .= " AND fo.order_id = " . $this->db->escape($order_id);
        }

        $sql .= " ORDER BY fo.order_id, d.transport_batch_number";

        $orphaned = $this->db->query($sql)->result_array();

        foreach ($orphaned as $batch) {
            // FIXED: Get officer from existing batch of the same order
            // If order already has a batch assigned, use that officer
            // Otherwise, get from dispatch approval
            $existing_officer_sql = "
                SELECT DISTINCT transport_officer_id
                FROM transport_deliveries
                WHERE order_id = ?
                AND transport_officer_id IS NOT NULL
                LIMIT 1
            ";

            $existing_officer = $this->db->query($existing_officer_sql, [
                $batch['order_id']
            ])->row();

            if ($existing_officer) {
                // Use the officer already assigned to this order
                $officer_id = $existing_officer->transport_officer_id;
            } else {
                // Fallback: get from dispatch approval
                $dispatch_sql = "
                    SELECT DISTINCT d.approved_by
                    FROM dispatches d
                    JOIN factory_orders fo ON d.factory_order_id = fo.factory_order_id
                    WHERE d.transport_batch_number = ?
                    AND fo.order_id = ?
                    AND d.status = 'approved'
                    LIMIT 1
                ";

                $dispatch_result = $this->db->query($dispatch_sql, [
                    $batch['transport_batch_number'],
                    $batch['order_id']
                ])->row();

                $officer_id = $dispatch_result ? $dispatch_result->approved_by : NULL;
            }

            $exists = $this->db
                ->where('order_id', $batch['order_id'])
                ->where('batch_number', $batch['transport_batch_number'])
                ->get('transport_deliveries')
                ->num_rows();

            if ($exists == 0) {
                $data = [
                    'order_id' => $batch['order_id'],
                    'batch_number' => $batch['transport_batch_number'],
                    'transport_officer_id' => $officer_id,
                    'dispatch_date' => date('Y-m-d'),
                    'status' => 'pending',
                    'created_at' => date('Y-m-d H:i:s')
                ];

                $this->db->insert('transport_deliveries', $data);
            }
        }
    }

    /**
     * Create new delivery batch
     */
    public function create_delivery_batch($order_id, $officer_id, $dispatch_ids = []) {
        $this->db->trans_start();

        if (!empty($dispatch_ids)) {
            $dispatch = $this->db
                ->select('transport_batch_number')
                ->where_in('id', $dispatch_ids)
                ->where('transport_batch_number IS NOT NULL')
                ->limit(1)
                ->get('dispatches')
                ->row();

            if ($dispatch && $dispatch->transport_batch_number) {
                $batch_number = $dispatch->transport_batch_number;
            } else {
                $batch_number = $this->get_next_batch_number($order_id);
            }
        } else {
            $batch_number = $this->get_next_batch_number($order_id);
        }

        $existing = $this->db
            ->where('order_id', $order_id)
            ->where('batch_number', $batch_number)
            ->get('transport_deliveries')
            ->row();

        if ($existing) {
            $this->db->trans_complete();
            return $existing->id;
        }

        $data = [
            'order_id' => $order_id,
            'batch_number' => $batch_number,
            'transport_officer_id' => $officer_id,
            'dispatch_date' => date('Y-m-d'),
            'status' => 'pending'
        ];
        $this->db->insert('transport_deliveries', $data);
        $delivery_id = $this->db->insert_id();

        if (!empty($dispatch_ids)) {
            $this->db->where_in('id', $dispatch_ids);
            $this->db->where('transport_batch_number IS NULL');
            $this->db->update('dispatches', [
                'transport_batch_number' => $batch_number
            ]);
        }

        $this->db->trans_complete();
        return $delivery_id;
    }

    /**
     * Helper function to get next batch number for an order
     */
    private function get_next_batch_number($order_id) {
        $this->db->select('COALESCE(MAX(batch_number), 0) + 1 as next_batch');
        $this->db->where('order_id', $order_id);
        $result = $this->db->get('transport_deliveries')->row();
        return $result ? $result->next_batch : 1;
    }

    /**
     * Get batch items
     */
    public function get_batch_items($order_id, $batch_number) {
        $this->db->select('
            d.item_id,
            fo.factory_type,
            COALESCE(si.name, cmi.name) as item_name,
            SUM(d.bundle) as bundle,
            SUM(d.box) as box,
            SUM(d.bigBox) as bigBox
        ');
        $this->db->from('dispatches d');
        $this->db->join('factory_orders fo', 'd.factory_order_id = fo.factory_order_id');
        $this->db->join('sparkles si', 'si.id = d.item_id AND fo.factory_type = "sparkle"', 'left');
        $this->db->join('color_matches cmi', 'cmi.id = d.item_id AND fo.factory_type = "color_match"', 'left');

        $this->db->where('fo.order_id', $order_id);
        $this->db->where('d.transport_batch_number', $batch_number);
        $this->db->where('d.status', 'approved');

        $this->db->group_by('d.item_id, fo.factory_type, si.name, cmi.name');
        $this->db->order_by('item_name');

        return $this->db->get()->result_array();
    }

    /**
     * Get orders ready for transport - Shows ALL BATCHES per order
     * FIXED: Syncs batches before returning to catch newly added dispatches
     */
    public function get_ready_for_transport_orders() {
        // IMPORTANT: Sync all batches first to catch newly added dispatches
        $this->auto_sync_batch_numbers();
        
        $sql = "
            SELECT 
                td.id AS delivery_id,
                td.order_id,
                td.batch_number,
                td.dispatch_date,
                td.created_at, 
                td.status AS delivery_status,
                td.signed_pdf,
                td.signature_uploaded_at,
                td.delivered_at,
                td.generated_at,
                o.customerName,
                o.mobile,
                o.city,
                o.transport_name,
                o.deliveryDate,
                o.ref_no,
                o.assigned_transport_officer_id,
                u.username AS delivery_officer_name,
                COALESCE(
                    (
                        SELECT COUNT(DISTINCT d.id)
                        FROM dispatches d
                        JOIN factory_orders fo ON d.factory_order_id = fo.factory_order_id
                        WHERE fo.order_id = td.order_id
                        AND d.transport_batch_number = td.batch_number
                        AND d.status = 'approved'
                    ),
                    0
                ) AS dispatched_count
            FROM transport_deliveries td
            JOIN orders o ON o.order_id = td.order_id
            LEFT JOIN users u ON u.id = td.transport_officer_id
            WHERE COALESCE(
                (
                    SELECT COUNT(DISTINCT d.id)
                    FROM dispatches d
                    JOIN factory_orders fo ON d.factory_order_id = fo.factory_order_id
                    WHERE fo.order_id = td.order_id
                    AND d.transport_batch_number = td.batch_number
                    AND d.status = 'approved'
                ),
                0
            ) > 0
            ORDER BY td.id DESC, o.deliveryDate DESC
        ";

        return $this->db->query($sql)->result_array();
    }

    /**
     * Assign officer and create all batches
     * NOW WITH AUTO SYNC - No manual sync needed!
     */
    public function assign_officer($order_id, $officer_id) {
        $this->db->trans_start();

        // Auto sync first - creates any missing batches for this order
        $this->auto_sync_batch_numbers($order_id);

        $this->db->where('order_id', $order_id);
        $this->db->update('orders', [
            'assigned_transport_officer_id' => $officer_id
        ]);

        $existing = $this->db
            ->where('order_id', $order_id)
            ->get('transport_deliveries')
            ->num_rows();

        if ($existing == 0) {
            $sql = "
                SELECT id
                FROM dispatches
                WHERE status = 'approved'
                AND factory_order_id IN (
                    SELECT factory_order_id
                    FROM factory_orders
                    WHERE order_id = ?
                )
            ";

            $dispatches = $this->db->query($sql, [$order_id])->result_array();
            $dispatch_ids = array_column($dispatches, 'id');

            if (!empty($dispatch_ids)) {
                $this->create_delivery_batch($order_id, $officer_id, $dispatch_ids);
            }
        } else {
            // Update officer for ALL batches of this order
            $this->db->where('order_id', $order_id);
            $this->db->update('transport_deliveries', [
                'transport_officer_id' => $officer_id
            ]);
        }

        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    /**
     * Get delivery details
     */
    public function get_delivery_details($delivery_id) {
        $this->db->select('o.*, td.*, u.username as officer_name');
        $this->db->from('transport_deliveries td');
        $this->db->join('orders o', 'td.order_id = o.order_id');
        $this->db->join('users u', 'td.transport_officer_id = u.id', 'left');
        $this->db->where('td.id', $delivery_id);
        $delivery = $this->db->get()->row_array();

        if (!$delivery) return null;

       $this->db->select('
    d.item_id,
    fo.factory_type,
    dh.action_by,
    MAX(dh.created_at) as dispatch_date,
    COALESCE(si.name, cmi.name) as item_name,
    SUM(d.bundle) as bundle,
    SUM(d.box) as box,
    SUM(d.bigBox) as bigBox
');

        $this->db->from('dispatches d');
        $this->db->join('factory_orders fo', 'd.factory_order_id = fo.factory_order_id');
        $this->db->join('dispatch_history dh', 'd.id = dh.dispatch_id AND dh.action = "approved"', 'left');
        $this->db->join('sparkles si', 'si.id = d.item_id AND fo.factory_type = "sparkle"', 'left');
        $this->db->join('color_matches cmi', 'cmi.id = d.item_id AND fo.factory_type = "color_match"', 'left');
        $this->db->where('fo.order_id', $delivery['order_id']);
        $this->db->where('d.transport_batch_number', $delivery['batch_number']);
        $this->db->where('d.status', 'approved');

        $this->db->group_by('d.item_id, fo.factory_type, dh.action_by, si.name, cmi.name');
        $this->db->order_by('item_name');

        $delivery['dispatch_items'] = $this->db->get()->result_array();

        return $delivery;
    }

    /**
     * Mark PDF as generated
     */
    public function mark_pdf_generated($delivery_id) {
        $this->db->where('id', $delivery_id);
        return $this->db->update('transport_deliveries', [
            'generated_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Upload signed PDF
     */
    public function upload_signed_pdf($delivery_id, $pdf_filename, $user_id) {
        $data = [
            'signed_pdf' => $pdf_filename,
            'signature_uploaded_at' => date('Y-m-d H:i:s'),
            'status' => 'delivered',
            'delivered_at' => date('Y-m-d H:i:s')
        ];

        $this->db->where('id', $delivery_id);
        return $this->db->update('transport_deliveries', $data);
    }

    /**
     * Get delivery batches for an order - Shows ALL BATCHES
     */
    public function get_order_batches($order_id) {
        $this->db->select('
            td.*,
            u.username as officer_name,
            COALESCE(COUNT(DISTINCT d.id), 0) as item_count
        ');
        $this->db->from('transport_deliveries td');
        $this->db->join('users u', 'td.transport_officer_id = u.id', 'left');
        $this->db->join('factory_orders fo', 'fo.order_id = td.order_id', 'left');
        $this->db->join(
            'dispatches d',
            'd.factory_order_id = fo.factory_order_id 
            AND d.transport_batch_number = td.batch_number
            AND d.status = "approved"',
            'left'
        );

        $this->db->where('td.order_id', $order_id);
        $this->db->group_by('td.id');
        $this->db->order_by('td.batch_number', 'DESC');
        
        return $this->db->get()->result_array();
    }

    /**
     * Get transport officers
     */
    public function get_transport_officers() {
        $this->db->select('id, username, email');
        $this->db->where('role', 4);
        $this->db->order_by('username', 'DESC');
        return $this->db->get('users')->result_array();
    }

    /**
     * Get officer stats
     */
    public function get_officer_stats($officer_id) {
        $this->db->select('
            COUNT(*) as total_deliveries,
            SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = "in_transit" THEN 1 ELSE 0 END) as in_transit,
            SUM(CASE WHEN status = "delivered" THEN 1 ELSE 0 END) as delivered
        ');
        $this->db->where('transport_officer_id', $officer_id);
        $result = $this->db->get('transport_deliveries')->row_array();
        
        return [
            'total_deliveries' => (int)($result['total_deliveries'] ?? 0),
            'pending' => (int)($result['pending'] ?? 0),
            'in_transit' => (int)($result['in_transit'] ?? 0),
            'delivered' => (int)($result['delivered'] ?? 0)
        ];
    }
}