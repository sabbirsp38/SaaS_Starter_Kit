<?php

namespace App\Session;

use Illuminate\Session\DatabaseSessionHandler as BaseDatabaseSessionHandler;

class DatabaseSessionHandler extends BaseDatabaseSessionHandler
{
    /**
     * Store a stable public identifier alongside the session so the session list
     * can mark the current session even when the payload is encrypted.
     *
     * @param  string  $data
     * @return array<string, mixed>
     */
    protected function getDefaultPayload($data)
    {
        $payload = parent::getDefaultPayload($data);

        if ($this->container && $this->container->bound('session')) {
            $publicId = $this->container->make('session')->driver()->get('session_public_id');
            $payload['public_id'] = is_string($publicId) ? $publicId : null;
        }

        return $payload;
    }
}
