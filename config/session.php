<?php

if (session_status() === PHP_SESSION_NONE) {

    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

    // Check HTTPS connection
    $isHttps = !empty($_SERVER["HTTPS"])
        && $_SERVER["HTTPS"] !== "off";

    // Session cookie settings
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "httponly" => true,
        "secure" => $isHttps,
        "samesite" => "Lax"
    ]);

    session_start();
}