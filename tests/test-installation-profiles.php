<?php

require_once __DIR__ . '/../scripts/install-profile.php';

function expect_profile(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$emptyRoot = __DIR__ . '/missing-installation-profile-assets';
$clean = installation_profile_data($emptyRoot, INSTALLATION_DEFAULT_PROFILE);
expect_profile(INSTALLATION_DEFAULT_PROFILE === 'clean-mmk-v3' && $clean['tables'] === [] && $clean['owner_id'] === 1,
    'Clean MMK must reserve the first owner and contain zero business rows.');
expect_profile($clean['digest'] === hash('sha256', '{"format":"furnishme-clean-mmk-v3","owner_id":1,"tables":[]}'),
    'The versioned empty payload identity must remain stable.');

foreach (['clean-mmk-v2', 'clean-mmk-v1', 'clean-v2', 'clean', 'populated', 'base', 'assessment'] as $profile) {
    try {
        installation_profile_data($emptyRoot, $profile);
        throw new LogicException('A legacy profile unexpectedly loaded in the MMK release.');
    } catch (RuntimeException $exception) {
        expect_profile(str_contains($exception->getMessage(), 'matching private release'),
            'Legacy recovery must use its own private source release.');
    }
}
fwrite(STDOUT, "PASS Clean MMK profile, fingerprint, and legacy profile exclusion.\n");
