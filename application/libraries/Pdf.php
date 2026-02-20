<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . '../vendor/tecnickcom/tcpdf/tcpdf.php';

class Pdf extends TCPDF {

    public function __construct() {
        parent::__construct();
    }

  
    public function Footer() {
      
        $this->SetY(-15);

     
        $this->SetFont('helvetica', 'I', 10);

      
        $pageNumberText = 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages();

     
        $this->Cell(0, 10, $pageNumberText, 0, 0, 'C');
    }
}
