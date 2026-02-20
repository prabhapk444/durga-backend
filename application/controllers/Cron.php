<?php
defined('BASEPATH') OR exit('No direct script access allowed');

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class Cron extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->model('Notification_model');
        $this->load->library('GoogleDriveClient');
    }


    public function delete_old_notifications() {
        if (!$this->input->is_cli_request()) {
            show_error('Direct access not allowed');
            return;
        }

        $deleted = $this->Notification_model->delete_old_read_notifications(30);

        if ($deleted) {
            echo "Old read notifications deleted successfully.\n";
        } else {
            echo "No notifications deleted or error occurred.\n";
        }
    }

   public function export_completed_orders_grouped()
{
    if (!$this->input->is_cli_request()) {
        show_error('Direct access not allowed');
        return;
    }

    $factoryOrders = $this->db
        ->where('status', 'Completed')
        ->get('factory_orders')
        ->result_array();

    if (empty($factoryOrders)) {
        echo "No completed factory orders found.\n";
        return;
    }

    $grouped = [];

    foreach ($factoryOrders as $fo) {

        $orderId = $fo['order_id'];

        $dispatches = $this->db
            ->where('factory_order_id', $fo['factory_order_id'])
            ->where('status', 'approved')
            ->get('dispatches')
            ->result_array();

        foreach ($dispatches as $d) {

            // unique key for grouping
            $key = $fo['factory_order_id'] . '_' . $fo['factory_type'] . '_' . $d['item_id'];

            if (!isset($grouped[$key])) {

                // Get item name
                if ($fo['factory_type'] === 'sparkle') {
                    $item = $this->db->select('name')
                        ->where('id', $d['item_id'])
                        ->get('sparkles')
                        ->row();
                } else {
                    $item = $this->db->select('name')
                        ->where('id', $d['item_id'])
                        ->get('color_matches')
                        ->row();
                }

                $grouped[$key] = [
                    'order_id' => $orderId,
                    'item_name' => $item ? $item->name : 'Unknown',
                    'factory_type' => $fo['factory_type'],
                    'bundle' => 0,
                    'box' => 0,
                    'bigBox' => 0
                ];
            }

            // accumulate values
            $grouped[$key]['bundle'] += (int)$d['bundle'];
            $grouped[$key]['box'] += (int)$d['box'];
            $grouped[$key]['bigBox'] += (int)$d['bigBox'];
        }
    }

    if (empty($grouped)) {
        echo "No dispatch data found.\n";
        return;
    }

    // Prepare Excel rows
    $rows = [];
    $sno = 1;

    foreach ($grouped as $g) {

        if ($g['factory_type'] === 'sparkle') {
            $boxPerBundle = $g['bundle'] > 0 ? round($g['box'] / $g['bundle']) : 0;
            $totalQuantity = $g['box'];
        } else {
            $boxPerBundle = $g['bundle'] > 0 ? round($g['bigBox'] / $g['bundle']) : 0;
            $totalQuantity = $g['bigBox'];
        }

        $rows[] = [
            $sno++,
            $g['order_id'],
            $g['item_name'],
            $g['bundle'],
            $boxPerBundle,
            $totalQuantity
        ];
    }

    // Create Excel
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->fromArray([
        ['S.No', 'Order ID', 'Item Name', 'Bundle', 'Box Per Bundle', 'Total Quantity']
    ]);

    $sheet->fromArray($rows, null, 'A2');

    $fileName = 'completed_orders_grouped_' . date('Ymd') . '.xlsx';
    $tempPath = sys_get_temp_dir() . '/' . $fileName;

    (new Xlsx($spreadsheet))->save($tempPath);

    try {
        $result = $this->googledriveclient->uploadFile(
            $tempPath,
            $fileName,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        echo "Grouped Excel uploaded: {$result->webViewLink}\n";
    } catch (Exception $e) {
        echo "Upload error: " . $e->getMessage() . "\n";
    }

    unlink($tempPath);
    echo "Grouped export completed successfully.\n";
}


}
