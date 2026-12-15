<?php

defined('BASEPATH') or exit('No direct script access allowed');

include_once APPPATH . '/libraries/pdf/App_pdf.php';

class Project_data_pdf extends App_pdf
{
    protected $project_id;

    protected $render_cover_page = false;
    protected $is_ending_page = false;

    protected $page_width;
    protected $page_height;

    public function __construct($project_id)
    {
        parent::__construct();

        $this->project_id = $project_id;

        $this->page_width = $this->getPageDimensions()['wk'];
        $this->page_height = $this->getPageDimensions()['hk'];
        
        // Add Cover page
        $this->getCoverPage();
    }

    public function prepare()
    {
        $project = $this->ci->projects_model->get($this->project_id);
        $this->SetTitle($project->name);
        $members                = $this->ci->projects_model->get_project_members($project->id);
        $project->currency_data = $this->ci->projects_model->get_currency($project->id);

        // Add <br /> tag and wrap over div element every image to prevent overlaping over text
        $project->description = preg_replace('/(<img[^>]+>(?:<\/img>)?)/i', '<br><br><div>$1</div><br><br>', $project->description);

        $data['project']    = $project;
        $data['milestones'] = $this->ci->projects_model->get_milestones($project->id);
        $data['timesheets'] = $this->ci->projects_model->get_timesheets($project->id);

        $data['tasks']             = $this->ci->projects_model->get_tasks($project->id, [], false);
        $data['total_logged_time'] = seconds_to_time_format($this->ci->projects_model->total_logged_time($project->id));
        if ($project->deadline) {
            $data['total_days'] = round((human_to_unix($project->deadline . ' 00:00') - human_to_unix($project->start_date . ' 00:00')) / 3600 / 24);
        } else {
            $data['total_days'] = '/';
        }
        $data['total_members'] = count($members);
        $data['total_tickets'] = total_rows(db_prefix().'tickets', [
                'project_id' => $project->id,
            ]);
        $data['total_invoices'] = total_rows(db_prefix().'invoices', [
                'project_id' => $project->id,
            ]);

        $this->ci->load->model('invoices_model');

        $data['invoices_total_data'] = $this->ci->invoices_model->get_invoices_total([
                'currency'   => $project->currency_data->id,
                'project_id' => $project->id,
            ]);

        $data['total_milestones']     = count($data['milestones']);
        $data['total_files_attached'] = total_rows(db_prefix().'project_files', [
                'project_id' => $project->id,
            ]);
        $data['total_discussion'] = total_rows(db_prefix().'projectdiscussions', [
                'project_id' => $project->id,
            ]);
        $data['members'] = $members;

        $this->set_view_vars($data);

        return $this->build();
    }


    // Page header
    public function Header()
    {
        if (($this->render_cover_page == false && $this->page > 1) || $this->is_ending_page == false) {
            $this->setFont($this->get_font_name());

            $header_text = getPdfOptions('project_data', 'header', 'text');

            $pdf_header_image = getPdfOptions('project_data', 'header', 'image');
            $image_path = custom_pdf_image_path('project_data', $pdf_header_image);
            if (!empty($header_text) || $image_path) {
                if ($image_path) {
                    $this->Image($image_path, 0, 0, $this->getPageDimensions()['wk'], 30);
                }
                if (!empty($header_text)) {
                    $this->writeHTMLCell(0, 0, 10, 12, $header_text, 0, 0, 0, true, '', true);
                }

                $this->SetTopMargin(35);
            }
        }
    }

    // Page footer
    public function Footer()
    {
        if ($this->render_cover_page === false && $this->is_ending_page === false || ($this->page > 1 && $this->is_ending_page === false)) {
            $this->setFont($this->get_font_name());

            $footer_text = getPdfOptions('project_data', 'footer', 'text');

            $pdf_footer_image = getPdfOptions('project_data', 'footer', 'image');
            $image_path = custom_pdf_image_path('project_data', $pdf_footer_image);
            if (!empty($footer_text) || $image_path) {
                if ($image_path) {
                    $this->Image($image_path, 0, $this->page_height - 30, $this->page_width, 30);
                }
                if (!empty($footer_text)) {
                    $this->writeHTMLCell(0, 0, 10, -12, $footer_text, 0, 0, 0, true, '', true);
                }

                $this->SetFooterMargin(90);
            }
        }
    }

    // Closing page
    public function Close()
    {
        if (hooks()->apply_filters('process_pdf_signature_on_close', true)) {
            $this->processSignature();
        }

        hooks()->do_action('pdf_close', ['pdf_instance' => $this, 'type' => $this->type()]);

        $this->last_page_flag = true;

        if (!empty(getPdfOptions('project_data', 'closing_page', 'image')) || !empty(getPdfOptions('project_data', 'closing_page', 'text'))) {
            $this->AddPage();
            $this->is_ending_page = true;
            $bMargin = $this->getBreakMargin();
            $auto_page_break = $this->getAutoPageBreak();
            $this->SetAutoPageBreak(false, 0);

            $pdf_cover_image = getPdfOptions('project_data', 'closing_page', 'image');
            $close_page_text = getPdfOptions('project_data', 'closing_page', 'text');

            $parsedClosePageText = parsePDFMergeFields('projects', $close_page_text, $this->project_id);

            $align_from_left = getPdfOptions('project_data', 'closing_page', 'align_from_left');
            $align_from_top = getPdfOptions('project_data', 'closing_page', 'align_from_top');
            $img_file = custom_pdf_image_path('project_data', $pdf_cover_image);

            if ($img_file) {
                $this->Image($img_file, 0, 0, $this->page_width, $this->page_height, '', '', '', false, 300, '', false, false, 0);
            }
$this->writeHTMLCell(0, 0, $align_from_left, $align_from_top, $parsedClosePageText, 0, 0, 0, true, '', true);

            $this->SetAutoPageBreak($auto_page_break, $bMargin);
            $this->setPageMark();
        }

        TCPDF::Close();
    }

    protected function type()
    {
        return 'project-data';
    }


    // Cover page
    protected function getCoverPage()
    {
        if (!empty(getPdfOptions('project_data', 'cover_page', 'image')) || !empty(getPdfOptions('project_data', 'cover_page', 'text'))) {
            $this->render_cover_page = true;
            $bMargin = $this->getBreakMargin();
            $auto_page_break = $this->getAutoPageBreak();
            $this->SetAutoPageBreak(false, 0);

            $pdf_cover_image = getPdfOptions('project_data', 'cover_page', 'image');
            $cover_page_text = getPdfOptions('project_data', 'cover_page', 'text');

            $align_from_left = getPdfOptions('project_data', 'cover_page', 'align_from_left');
            $align_from_top = getPdfOptions('project_data', 'cover_page', 'align_from_top');

            $parsedCoverPageText = parsePDFMergeFields('projects', $cover_page_text, $this->project_id);

            $img_file = custom_pdf_image_path('project_data', $pdf_cover_image);

            if ($img_file) {
                $this->Image($img_file, 0, 0, $this->page_width, $this->page_height, '', '', '', false, 300, '', false, false, 0);
            }
$this->writeHTMLCell(0, 0, $align_from_left, $align_from_top, $parsedCoverPageText, 0, 0, 0, true, '', true);

            // restore auto-page-break status
            $this->SetAutoPageBreak($auto_page_break, $bMargin);
            // set the starting point for the page content
            $this->setPageMark();

            $this->AddPage();
        }
    }

    protected function file_path()
    {
        $customPath = APPPATH . 'views/admin/projects/my_export_data_pdf.php';
        $actualPath = APPPATH . 'views/admin/projects/export_data_pdf.php';

        if (file_exists($customPath)) {
            $actualPath = $customPath;
        }

        return $actualPath;
    }

    public function get_format_array()
    {
        return  [
            'orientation' => 'L',
            'format'      => 'landscape',
        ];
    }
}
