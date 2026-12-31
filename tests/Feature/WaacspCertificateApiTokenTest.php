<?php

namespace Tests\Feature;

use App\Services\CertificateService;
use Tests\TestCase;

class WaacspCertificateApiTokenTest extends TestCase
{
    public function test_certificate_endpoint_uses_the_shared_configured_token(): void
    {
        config(['services.waacsp_membership.api_token' => 'shared-test-token']);
        $service = $this->mock(CertificateService::class);
        $service->shouldReceive('normalizeCertificateNumber')->with('TEST-123')->once()->andReturn('TEST-123');
        $service->shouldReceive('verify')->with('TEST-123')->once()->andReturn(['status' => true, 'status_code' => 200]);
        $this->withHeader('token', base64_encode(base64_encode('shared-test-token')))
            ->postJson('/api/verify-certificate', ['certificate_number' => 'TEST-123'])
            ->assertOk()->assertJson(['status' => true]);
    }

    /** @dataProvider invalidTokens */
    public function test_invalid_tokens_are_rejected(string $header): void
    {
        config(['services.waacsp_membership.api_token' => 'shared-test-token']);
        $this->mock(CertificateService::class)->shouldNotReceive('verify');
        $this->withHeader('token', $header)->postJson('/api/verify-certificate', ['certificate_number' => 'TEST-123'])
            ->assertUnauthorized()->assertJson(['error' => 'Could not honour request, Invalid Credentials']);
    }

    public static function invalidTokens(): array
    {
        return [[''], ['invalid!'], [base64_encode(base64_encode('wrong-token'))]];
    }

    public function test_missing_server_token_cannot_authenticate_an_empty_request(): void
    {
        config(['services.waacsp_membership.api_token' => null]);
        $this->mock(CertificateService::class)->shouldNotReceive('verify');
        $this->postJson('/api/verify-certificate', ['certificate_number' => 'TEST-123'])
            ->assertStatus(503)->assertJson(['error' => 'EmployMe WAACSP API token is not configured.']);
    }
}
