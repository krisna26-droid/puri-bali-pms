<?php

namespace Tests\Unit;

use App\Core\Logging\SanitizeSensitiveDataTap;
use PHPUnit\Framework\TestCase;

class SensitiveLogSanitizerTest extends TestCase
{
    public function test_sensitive_keys_are_redacted_recursively(): void
    {
        $input = [
            'user_id' => 'usr-123',
            'password' => 'SuperSecret123!',
            'x-callback-token' => 'xnd_token_abc',
            'nested' => [
                'id_number_encrypted' => 'enc_ktp_999',
                'card_number' => '4111111111111111',
                'safe_field' => 'Puri Bali Boutique Hotel',
            ],
        ];

        $result = SanitizeSensitiveDataTap::sanitizeArray($input);

        $this->assertSame('usr-123', $result['user_id']);
        $this->assertSame('[REDACTED]', $result['password']);
        $this->assertSame('[REDACTED]', $result['x-callback-token']);
        $this->assertSame('[REDACTED]', $result['nested']['id_number_encrypted']);
        $this->assertSame('[REDACTED]', $result['nested']['card_number']);
        $this->assertSame('Puri Bali Boutique Hotel', $result['nested']['safe_field']);
    }
}
