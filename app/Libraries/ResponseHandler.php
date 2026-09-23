<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Response;

/**
 * ResponseHandler Library
 * 
 * Provides consistent API response formatting across the application.
 * Based on ClientRamp response pattern.
 * 
 * @package HealthSphere
 * @author  HealthSphere Development Team
 * @version 1.0.0
 */
class ResponseHandler extends Response
{
    protected $response;
    protected $request;

    public function __construct()
    {
        $this->response = service('response');
        $this->request = service('request');
    }

    /**
     * Send standardized API response
     *
     * @param mixed       $data    Response data payload
     * @param string      $message Human-readable message
     * @param int|null    $status  HTTP status code
     * @param string      $locale  Locale for internationalization
     * @return Response
     */
    public function send($data = null, string $message = '', ?int $status = null, $locale = "en")
    {
        if ($data === null && $status === null) {
            // A caller passing no data and no explicit status means "nothing
            // to return, and no error occurred" (e.g. sendApiResponse(null,
            // 'X deleted successfully')) — every real call site with this
            // exact shape in this codebase (DeviceController::delete(),
            // ExerciseController::delete(), StepsController::delete()) is a
            // success case, not a not-found case; every genuine 404 in this
            // app already passes 404 explicitly (31 call sites do). This
            // used to default to 404, which meant those three delete
            // endpoints returned HTTP 404 "Not Found" on a *successful*
            // delete — confirmed by a failing regression test whose message
            // read "... deleted successfully" while its status was 404.
            $status = 200;
            $output = null;
        } elseif ($data === null && is_numeric($status)) {
            $output = null;
        } else {
            $status ??= 200;
            $output = $data;
        }

        // Clean the message to prevent newline issues in HTTP headers
        $cleanMessage = str_replace(["\r\n", "\r", "\n", "\t"], ' ', trim($message));

        $responseData = [
            'data' => $output,
            'message' => $cleanMessage,
            'status' => $status,
        ];
        // Add CORS headers - Get origin from request
        $origin = $this->request->getHeaderLine('Origin') ?: '*';
        $this->response->setHeader('Access-Control-Allow-Origin', $origin);
        $this->response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS');
        $this->response->setHeader('Access-Control-Allow-Headers', 'Origin, X-Requested-With, Content-Type, Accept, Authorization');
        $this->response->setHeader('Access-Control-Max-Age', '7200');


        return $this->response->setJSON($responseData)->setStatusCode($status, $cleanMessage);
    }
}



