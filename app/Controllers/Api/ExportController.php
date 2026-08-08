<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Libraries\ReportExportService;

class ExportController extends BaseController
{
    /**
     * Synchronously generate and download export (PDF or CSV)
     * GET /api/reports/export?format=pdf|csv&module=all|scheduler|device_guider|food_lens|steps|therapist
     */
    public function export(): ResponseInterface
    {
        try {
            $userId = $this->current_user_id;
            if (!$userId) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $format = strtolower($this->request->getGet('format') ?? 'pdf');
            if (!in_array($format, ['pdf', 'csv'])) {
                return sendApiResponse(null, 'Invalid export format. Allowed: pdf, csv', 400);
            }

            $module = strtolower($this->request->getGet('module') ?? 'all');

            $service = new ReportExportService();
            $export = $service->generateExport($userId, $format, $module);

            return $this->response
                ->setHeader('Content-Type', $export['content_type'])
                ->setHeader('Content-Disposition', 'attachment; filename="' . $export['filename'] . '"')
                ->setBody($export['content']);
        } catch (\Throwable $e) {
            log_message('error', 'Synchronous export error: ' . $e->getMessage() . ' ' . $e->getTraceAsString());
            return sendApiResponse(null, 'Failed to generate export: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Asynchronously request report generation (job queued)
     * POST /api/reports/request-async
     * Body: { format: "pdf|csv", module: "all|scheduler|device_guider|food_lens|steps|therapist" }
     */
    public function requestAsync(): ResponseInterface
    {
        try {
            $userId = $this->current_user_id;
            if (!$userId) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $json = $this->request->getJSON(true) ?? [];
            $format = strtolower($json['format'] ?? $this->request->getPost('format') ?? 'pdf');
            $module = strtolower($json['module'] ?? $this->request->getPost('module') ?? 'all');

            if (!in_array($format, ['pdf', 'csv'])) {
                return sendApiResponse(null, 'Invalid export format. Allowed: pdf, csv', 400);
            }

            helper('queue');
            $jobId = queue_job('generate_report', [
                'user_id' => $userId,
                'format'  => $format,
                'module'  => $module,
            ], 5);

            return sendApiResponse([
                'job_id' => $jobId,
                'status' => 'queued',
                'message'=> "Report generation queued successfully. You will receive a notification when it's ready."
            ], 'Report requested successfully', 202);
        } catch (\Throwable $e) {
            log_message('error', 'Async export request error: ' . $e->getMessage() . ' ' . $e->getTraceAsString());
            return sendApiResponse(null, 'Failed to queue report generation', 500);
        }
    }

    /**
     * Download generated report
     * GET /api/reports/download?file=filename.pdf
     */
    public function download(): ResponseInterface
    {
        try {
            $userId = $this->current_user_id;
            if (!$userId) {
                return sendApiResponse(null, 'User not authenticated', 401);
            }

            $filename = $this->request->getGet('file');
            if (!$filename || preg_match('/[^a-zA-Z0-9_\-\.]/', $filename)) {
                return sendApiResponse(null, 'Invalid filename', 400);
            }

            $filepath = WRITEPATH . 'uploads/reports/' . $filename;
            if (!file_exists($filepath)) {
                return sendApiResponse(null, 'Report file not found', 404);
            }

            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            $mime = match (strtolower($ext)) {
                'pdf' => 'application/pdf',
                'csv' => 'text/csv',
                'zip' => 'application/zip',
                default => 'application/octet-stream'
            };

            return $this->response
                ->setHeader('Content-Type', $mime)
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setBody(file_get_contents($filepath));
        } catch (\Throwable $e) {
            log_message('error', 'Report download error: ' . $e->getMessage() . ' ' . $e->getTraceAsString());
            return sendApiResponse(null, 'Failed to download report', 500);
        }
    }
}
