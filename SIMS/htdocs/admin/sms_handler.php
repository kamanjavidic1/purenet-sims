<?php
// =============================================================================
// A-SIMS: SMS Notification Handler
// =============================================================================
// This file contains functions to send SMS notifications to both technicians
// and clients using the Africa's Talking SMS API.
// =============================================================================

function sendTicketNotification($technician_phone, $ticket_id, $client_name, $client_address) {
    // --- IMPORTANT: Replace with your actual credentials ---
    $username = "PURENET";
    $apiKey   = "e34d037ed62ff7cb20e59ebbc28427ca9c25245367755cb0d8873a0b87a5638c";

    // Format the phone number to international format
    if (substr($technician_phone, 0, 1) === '0') {
        $technician_phone = '+254' . substr($technician_phone, 1);
    }

    // Create the SMS message for the technician
    $message = "New Job Ticket #{$ticket_id}\n";
    $message .= "Client: {$client_name}\n";
    $message .= "Address: {$client_address}\n";
    $message .= "Please check your dashboard for more details.";

    // --- API Call Logic (same for both functions) ---
    return sendSms($username, $apiKey, $technician_phone, $message);
}

// --- NEW FUNCTION FOR CLIENT NOTIFICATIONS ---
function sendClientNotification($client_phone, $ticket_id, $eta) {
    // --- IMPORTANT: Replace with your actual credentials ---
    $username = "PURENET";
    $apiKey   = "e34d037ed62ff7cb20e59ebbc28427ca9c25245367755cb0d8873a0b87a5638c";

    // Format the phone number
    if (substr($client_phone, 0, 1) === '0') {
        $client_phone = '+254' . substr($client_phone, 1);
    }

    // Create the SMS message for the client
    $message = "Dear Customer, a job ticket (#{$ticket_id}) has been created for your request.\n";
    $message .= "Our technician is scheduled to arrive around: {$eta}.\n";
    $message .= "Thank you for choosing PureNet Solutions.";

    // --- API Call Logic ---
    return sendSms($username, $apiKey, $client_phone, $message);
}


// --- Reusable cURL function to keep code DRY (Don't Repeat Yourself) ---
function sendSms($username, $apiKey, $recipient, $message) {
    $url = 'https://api.africastalking.com/version1/messaging';
    $data = [
        'username' => $username,
        'to'       => $recipient,
        'message'  => $message,
    ];

    $headers = [
        'Accept: application/json',
        'Content-Type: application/x-www-form-urlencoded',
        'apiKey: ' . $apiKey
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Africa's Talking returns a 201 status code on success
    return ($http_code == 201);
}
?>
