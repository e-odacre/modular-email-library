<?php

use App\Mcp\Servers\EmailServer;
use Laravel\Mcp\Facades\Mcp;

// Local only: Claude starts this as an Artisan command on this machine. No URL.
Mcp::local('email', EmailServer::class);
