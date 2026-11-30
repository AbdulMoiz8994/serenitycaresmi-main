<?php

/*
| AWS jobs (orchestrator modes from the 71-agent registry) that run under each
| Velora agent login. Informational: shown on the agent card and page so you can
| see which job uses which connection key. Add IDs here as jobs are wired.
*/

return [
    'authorizations' => [['EN-05', 'PA intake'], ['EN-06', 'PA renewal'], ['EN-08', 'Reassessment date']],
    'background' => [['DH-08', 'SAM · OIG · NSOPW'], ['DH-08', 'ICHAT · CHAMPS portals']],
    'billing' => [['CP', 'Home Help invoices'], ['CP', 'Availity claims'], ['EN-04', 'DAAA handoff'], ['CP', 'Sigma payments']],
    'communications' => [['FD-02', 'Email parser'], ['FD-03', 'Fax parser'], ['FD-08', 'Outbound fax']],
    'compliance' => [['CP-15', 'Monthly wellness call']],
    'document' => [['IN-01', 'Scan & read (OCR)'], ['FD', 'Document filing']],
    'forms' => [['DHS', 'DHS-390 · MSA-4676'], ['DHS', 'Live-in forms']],
    'intake' => [['IN-05', 'Profile pre-fill'], ['IN-06', 'Application QA'], ['IN-08', 'Lead follow-up'], ['IN-10', 'CHAMPS coverage']],
    'payroll' => [['CP', 'Monthly pay batch'], ['CP', 'Pay stubs']],
    'evv' => [['EV-01', 'Weekly EVV check']],
];
