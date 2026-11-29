<?php

return [
    'status_file' => env('BACKUP_STATUS_FILE'),
    'public_key_file' => env('BACKUP_STATUS_PUBLIC_KEY_FILE'),
    'environment' => env('BACKUP_STATUS_ENVIRONMENT'),
    'operator' => env('BACKUP_OPERATOR', 'Not assigned'),
    'deputy' => env('BACKUP_DEPUTY', 'Not assigned'),
    'escalation' => env('BACKUP_ESCALATION', 'Contact the office administrator to assign an operator and deputy.'),
];
