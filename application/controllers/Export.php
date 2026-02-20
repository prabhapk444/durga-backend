<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Export extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->database();
    }

    public function completed_orders_grouped_csv()
    {
        $sql = "
        SELECT 
            fo.order_id,
            fo.factory_type,
            d.item_id,

            CASE 
                WHEN fo.factory_type = 'sparkle' THEN s.name
                ELSE cm.name
            END AS item_name,

            SUM(d.bundle) AS bundle,

            SUM(
                CASE 
                    WHEN fo.factory_type = 'sparkle' THEN d.box
                    ELSE d.bigBox
                END
            ) AS total_quantity,

            MIN(d.dispatch_date) AS dispatch_date

        FROM factory_orders fo
        JOIN dispatches d 
            ON d.factory_order_id = fo.factory_order_id
            AND d.status = 'approved'

        LEFT JOIN sparkles s 
            ON s.id = d.item_id AND fo.factory_type = 'sparkle'

        LEFT JOIN color_matches cm 
            ON cm.id = d.item_id AND fo.factory_type = 'color_match'

        WHERE fo.status = 'Completed'

        GROUP BY fo.order_id, fo.factory_type, d.item_id, item_name
        ORDER BY fo.order_id
        ";

        $data = $this->db->query($sql)->result_array();

        if (empty($data)) {
            show_error('No data found');
            return;
        }

        // Set headers for CSV download
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="completed_orders_' . date('Ymd_His') . '.csv"');
        header('Cache-Control: no-cache');

        $output = fopen('php://output', 'w');

        // CSV Header row
        fputcsv($output, ['S.No', 'Order ID', 'Item Name', 'Bundle', 'Box Per Bundle', 'Total Quantity', 'Dispatch Date']);

        $sno = 1;
        foreach ($data as $d) {
            $boxPerBundle = $d['bundle'] > 0
                ? round($d['total_quantity'] / $d['bundle'])
                : 0;

            fputcsv($output, [
                $sno++,
                $d['order_id'],
                $d['item_name'],
                $d['bundle'],
                $boxPerBundle,
                $d['total_quantity'],
                $d['dispatch_date'], // earliest dispatch date
            ]);
        }

        fclose($output);
        exit;
    }
}
