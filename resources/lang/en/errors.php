<?php

declare(strict_types=1);

return [
    'duplicate_field' => 'Use a distinct audit field name for each selected attribute.',
    'invalid_exclusion' => 'Exclude only attributes declared by the audit policy.',
    'invalid_field' => 'Use an Eloquent attribute key and a stable audit field name.',
    'invalid_mask' => 'Enable masking only for a field declared by the audit policy.',
    'invalid_normalizer' => 'Configure a normalizer closure for a declared audit field.',
    'invalid_value' => 'The selected attribute could not be captured safely.',
    'mismatched_policy' => 'Compare snapshots taken with the same audit policy.',
    'relationship_field' => 'Select model attributes instead of relationships for audit.',
    'snapshot_serialization' => 'Prepare an audit entry before exporting audit data.',
    'example_save_failed' => 'The staff record could not be saved.',
];
