<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Transports extends CI_Controller {
    

    public function __construct() {
        parent::__construct();
        $this->load->model(['Transport_model','Jwt_model']);
        $this->load->helper('response');
        $this->load->library('GoogleDriveClient');
    }
   
    private function auth_role_check() {
        $user = $this->Jwt_model->verify_token(null);
        if (!$user) unauthorized("Invalid token");

        if (!isset($user->role) || !in_array($user->role, [1,2,4])) {
            forbidden("not allowed");
        }
        return $user;
    }


    
    public function sync_batches() {
        $user = $this->auth_role_check();
        
        // Only admin can run sync
        if (!$user || $user->role != 1) {
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Unauthorized - Admin only'
                ]));
        }

        try {
            $result = $this->Transport_model->sync_batch_numbers();

            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => $result['success'],
                    'message' => $result['success'] 
                        ? 'Batch numbers synced successfully' 
                        : 'Sync failed - database transaction error',
                    'records_created' => $result['created'],
                    'data' => $result
                ]));
        } catch (Exception $e) {
            return $this->output
                ->set_status_header(500)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Error during sync: ' . $e->getMessage()
                ]));
        }
    }


    /**
     * Get orders for transport officer
     * GET /transports/my-orders
     */
  public function my_orders() {
    $user = $this->auth_role_check();

    if (!$user || $user->role != 4) {
        return $this->output
            ->set_status_header(403)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => false,
                'message' => 'Unauthorized'
            ]));
    }

   
    $date = $this->input->get('date'); // YYYY-MM-DD

    $orders = $this->Transport_model->get_officer_orders($user->uid, $date);
    $stats  = $this->Transport_model->get_officer_stats($user->uid);

    return $this->output
        ->set_content_type('application/json')
        ->set_output(json_encode([
            'status' => true,
            'data' => $orders,
            'stats' => $stats
        ]));
}


    /**
     * Get delivery details
     * GET /api/transports/delivery/:id
     */
    public function get_delivery($delivery_id) {
        $user = $this->auth_role_check();
        
        $delivery = $this->Transport_model->get_delivery_details($delivery_id);

        if ($user->role == 4 && $delivery && $delivery['transport_officer_id'] != $user->uid) {
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Not your delivery'
                ]));
        }

        if (!$delivery) {
            return $this->output
                ->set_status_header(404)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Delivery not found'
                ]));
        }

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $delivery
            ]));
    }


  public function generate_pdf() {
    $user = $this->auth_role_check();

    if ($user->role != 4) {
        return $this->output
            ->set_status_header(403)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => false,
                'message' => 'Unauthorized'
            ]));
    }

    $input = json_decode($this->input->raw_input_stream, true);
    $delivery_id = $input['delivery_id'] ?? null;

    if (!$delivery_id) {
        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => false,
                'message' => 'Delivery ID required'
            ]));
    }

    $delivery = $this->Transport_model->get_delivery_details($delivery_id);
    if (!$delivery) {
        return $this->output
            ->set_status_header(404)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => false,
                'message' => 'Delivery not found'
            ]));
    }

    $receipt_number = 'DR' . str_pad($delivery['id'], 2, '0', STR_PAD_LEFT);

    /* ---------------- PDF INIT ---------------- */
    $this->load->library('pdf');
    $pdf = new Pdf();
    $pdf->SetCreator(PDF_CREATOR);
    $pdf->SetAuthor('Your Company');
    $pdf->SetTitle("Delivery Receipt Batch #{$delivery['batch_number']}");
    $pdf->SetMargins(15, 15, 15);
    $pdf->SetAutoPageBreak(true, 25);
    $pdf->setPrintFooter(true);
    $pdf->AddPage();

    

    $totalBundles = array_sum(array_column($delivery['dispatch_items'], 'bundle'));

    /* ---------------- TITLE ---------------- */
    $pdf->SetFont('helvetica', 'B', 22);
    $pdf->Cell(0, 12, 'DELIVERY RECEIPT', 0, 1, 'C');
    $pdf->Ln(8);

    /* ---------------- HEADER ---------------- */
    $pdf->SetFont('helvetica', '', 10);
    $headerHTML = '
    <table cellpadding="0" cellspacing="0" border="0" width="100%">
        <tr>
            <td width="50%" style="vertical-align: top; padding-right: 15px;">
                <p style="font-size: 11pt; font-weight: bold; margin: 0 0 10px 0; border-bottom: 2px solid #000; padding-bottom: 5px;">
                    CUSTOMER DETAILS
                </p>
                <table cellpadding="3" cellspacing="0" width="100%">
                    <tr><td width="30%"><b>Name:</b></td><td>' . htmlspecialchars($delivery['customerName']) . '</td></tr>
                    <tr><td><b>Phone:</b></td><td>' . htmlspecialchars($delivery['mobile'] ?? 'N/A') . '</td></tr>
                    <tr><td><b>City:</b></td><td>' . htmlspecialchars($delivery['city'] ?? 'N/A') . '</td></tr>
                </table>
            </td>
            <td width="50%" style="vertical-align: top; padding-left: 15px;">
                <p style="font-size: 11pt; font-weight: bold; margin: 0 0 10px 0; border-bottom: 2px solid #000; padding-bottom: 5px;">
                    DELIVERY INFORMATION
                </p>
                <table cellpadding="3" cellspacing="0" width="100%">
                    <tr><td width="40%"><b>Order No:</b></td><td>' . $delivery['order_id'] . '</td></tr>
                    <tr><td><b>Batch:</b></td><td>' . $delivery['batch_number'] . '</td></tr>
                    <tr><td><b>Transport:</b></td><td>' . htmlspecialchars($delivery['transport_name'] ?? 'N/A') . '</td></tr>
                    <tr><td><b>Receipt Number:</b></td><td>' . $receipt_number . '</td></tr>
                </table>
            </td>
        </tr>
    </table>
    <br/><br/>
    ';
    $pdf->writeHTML($headerHTML, true, false, false, false, '');

    /* ---------------- TOTAL BUNDLES ---------------- */
    $pdf->writeHTML(
        '<p style="font-size:10pt;font-weight:bold;">TOTAL BUNDLES: ' . $totalBundles . '</p><br/>',
        false, false, false, false, ''
    );

    /* ---------------- TABLE HEADER  ---------------- */
    $tableHeaderHTML = '
    <table border="1" cellpadding="6" cellspacing="0" width="100%" style="border-collapse:collapse;">
        <tr style="background-color:#2c3e50;color:#fff;">
            <th width="8%" align="center">S.No</th>
            <th width="40%" align="left">Name</th>
            <th width="15%" align="center">Bundle</th>
            <th width="20%" align="center">Box per Bundle</th>
            <th width="17%" align="center">Total Quantity</th>
        </tr>
    </table>
    ';
    $pdf->writeHTML($tableHeaderHTML, false, false, false, false, '');

    /* ---------------- TABLE BODY ---------------- */
    $tableHTML = '<table border="1" cellpadding="6" cellspacing="0" width="100%" style="border-collapse:collapse;"><tbody>';

    $sno = 1;
    $totalItems = count($delivery['dispatch_items']);
    $current = 1;

 foreach ($delivery['dispatch_items'] as $item) {
    $bundle = intval($item['bundle'] ?? 0);
    
    if ($item['factory_type'] === 'sparkle') {
        $boxPerBundleValue = ($bundle > 0) ? round(intval($item['box']) / $bundle) : 0;
        $totalQuantity = intval($item['box']);
    } else {
        // For color_match or others
        $boxPerBundleValue = ($bundle > 0) ? round(intval($item['bigBox']) / $bundle) : 0;
        $totalQuantity = intval($item['bigBox']);
    }

    $tableHTML .= '
        <tr>
            <td width="8%" align="center">' . $sno++ . '</td>
            <td width="40%">' . htmlspecialchars($item['item_name']) . '</td>
            <td width="15%" align="center">' . $bundle . '</td>
            <td width="20%" align="center">' . $boxPerBundleValue . '</td>
            <td width="17%" align="center">' . $totalQuantity . '</td>
        </tr>
    ';
    
    if ($current === $totalItems) {
        $tableHTML .= '<tr><td colspan="5" style="height:20px;"></td></tr>';
    }
    
    $current++;
}



    $tableHTML .= '</tbody></table>';
    $pdf->writeHTML($tableHTML, true, false, false, false, '');

    /* ---------------- SIGNATURE ---------------- */
    $footerHTML = '
    <br/><br/><br/>
    <table width="100%">
        <tr>
            <td width="50%"></td>
            <td width="50%" style="border-top:1px solid #000;text-align:center;padding-top:8px;">
                Receiver\'s Signature
            </td>
        </tr>
    </table>
    ';
    $pdf->writeHTML($footerHTML, true, false, false, false, '');

    $this->Transport_model->mark_pdf_generated($delivery_id);
    $customerName = str_replace(' ', '_', $delivery['customerName']);
    $pdf->Output("{$customerName}_{$delivery['batch_number']}_{$delivery['order_id']}.pdf", 'I');
    exit;
}



    public function upload_signed_pdf() {
        $user = $this->auth_role_check();
        
        if ($user->role != 4) {
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Unauthorized'
                ]));
        }

        $delivery_id = $this->input->post('delivery_id');

        if (!$delivery_id) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Delivery ID required'
                ]));
        }

        if (empty($_FILES['signed_pdf']['tmp_name'])) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'No file uploaded'
                ]));
        }

        $fileType = mime_content_type($_FILES['signed_pdf']['tmp_name']);
        if ($fileType !== 'application/pdf') {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Invalid file type. Only PDF allowed.'
                ]));
        }

        $this->load->library('GoogleDriveClient');

        $filePath = $_FILES['signed_pdf']['tmp_name'];
        $fileName = 'signed_delivery_' . $delivery_id . '_' . time() . '.pdf';

        try {
            $uploadedFile = $this->googledriveclient->uploadFile($filePath, $fileName);

            $result = $this->Transport_model->upload_signed_pdf(
                $delivery_id,
                $uploadedFile->id,
                $user->uid
            );

            if (!$result) {
                $this->googledriveclient->service->files->delete($uploadedFile->id);
                return $this->output
                    ->set_content_type('application/json')
                    ->set_output(json_encode([
                        'status' => false,
                        'message' => 'Failed to update database'
                    ]));
            }

            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => true,
                    'message' => 'Signed PDF uploaded successfully',
                    'fileId' => $uploadedFile->id
                ]));
        } catch (Exception $e) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Google Drive upload failed: ' . $e->getMessage()
                ]));
        }
    }

    /**
     * Admin assigns transport officer
     * POST /api/transports/assign-officer
     */
    public function assign_officer() {
        $user = $this->auth_role_check();
        
        if (!$user || !in_array($user->role, [1, 2])) { // admin or office
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Unauthorized'
                ]));
        }

        $input = json_decode($this->input->raw_input_stream, true);
        $order_id = $input['order_id'] ?? null;
        $officer_id = $input['officer_id'] ?? null;

        if (!$order_id || !$officer_id) {
            return $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Order ID and Officer ID required'
                ]));
        }

        $result = $this->Transport_model->assign_officer($order_id, $officer_id);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => $result,
                'message' => $result ? 'Transport officer assigned successfully' : 'Failed to assign officer'
            ]));
    }

    /**
     * Get orders ready for transport (Admin)
     * GET /api/transports/ready-orders
     */
    public function ready_orders() {
        $user = $this->auth_role_check();
        
        if (!$user || !in_array($user->role, [1, 2])) {
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Unauthorized'
                ]));
        }

        $orders = $this->Transport_model->get_ready_for_transport_orders();
        $officers = $this->Transport_model->get_transport_officers();

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => $orders,
                'transport_officers' => $officers
            ]));
    }

    /**
     * Get batch items for admin
     * GET /api/transports/batch-items/:order_id/:batch_number
     */
    public function batch_items($order_id, $batch_number) {
        $user = $this->auth_role_check();
        
        if (!$user || !in_array($user->role, [1, 2])) {
            return $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'status' => false,
                    'message' => 'Unauthorized - Admin/Office only'
                ]));
        }

        $items = $this->Transport_model->get_batch_items($order_id, $batch_number);

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'status' => true,
                'data' => [
                    'batch_number' => $batch_number,
                    'items' => $items
                ]
            ]));
    }
}
