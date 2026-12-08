<?php
$fromAddress = getenv('HOTEL_SHIFT_MAIL_FROM');

return [
    'from_address' => is_string($fromAddress) ? trim($fromAddress) : '',
];
