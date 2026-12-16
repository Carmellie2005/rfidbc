<?php

return [
    // Only these reverse proxies may supply the client IP used for throttling.
    'proxies' => env('TRUSTED_PROXIES') ?: [],
];
