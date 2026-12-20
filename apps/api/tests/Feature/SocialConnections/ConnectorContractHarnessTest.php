<?php

declare(strict_types=1);

use App\Modules\SocialConnections\Connectors\TestNetworkConnector;
use Tests\Support\ConnectorContractSuite;

it('passes the reusable connector contract harness for TestNetworkConnector', function (): void {
    $connector = new TestNetworkConnector('http://localhost:5173');
    ConnectorContractSuite::assertBasicContract($connector);

    $redirect = 'http://localhost:5173/api/v1/integrations/test_network/callback';
    $verifier = 'test-pkce-verifier-string-1234567890-abcdef';
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $connector->authorizationUrl('state-123', $challenge, $redirect);
    $code = "tn.full.{$challenge}";

    ConnectorContractSuite::assertOAuthLifecycle($connector, $code, $verifier, $redirect);
});
