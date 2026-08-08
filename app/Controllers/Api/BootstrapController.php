<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\DemoDataBootstrapService;
use CodeIgniter\HTTP\ResponseInterface;

class BootstrapController extends BaseController
{
    public function seedDemoUser(): ResponseInterface
    {
        try {
            $expectedSecret = (string) env('BOOTSTRAP_DEMO_SECRET');
            $providedSecret = (string) $this->request->getHeaderLine('X-Bootstrap-Secret');

            if ($expectedSecret === '') {
                return sendApiResponse(null, 'Bootstrap secret is not configured.', 500);
            }

            if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
                return sendApiResponse(null, 'Forbidden', 403);
            }

            $service = new DemoDataBootstrapService();
            $result = $service->seedDemoUser();

            return sendApiResponse($result, 'Demo user and related data seeded successfully', 201);
        } catch (\Throwable $e) {
            log_message('error', 'Demo bootstrap error: ' . $e->getMessage());
            return sendApiResponse(null, 'Failed to seed demo data', 500);
        }
    }
}
