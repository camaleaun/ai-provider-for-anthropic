<?php

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider\Authentication;

use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;

/**
 * Class for HTTP request authentication using an API key in a Anthropic API compliant way.
 *
 * A Claude subscription token (sk-ant-oat..., from `claude setup-token`) is sent as a Bearer token
 * with Claude Code's OAuth headers and request identity.
 *
 * @since 1.0.0
 */
class AnthropicApiKeyRequestAuthentication extends ApiKeyRequestAuthentication
{
    public const ANTHROPIC_API_VERSION = '2023-06-01';

    public const OAUTH_TOKEN_PREFIX = 'sk-ant-oat';

    public const OAUTH_BETA = 'oauth-2025-04-20';

    public const CLAUDE_CODE_BETA = 'claude-code-20250219';

    public const CLAUDE_CODE_VERSION = '2.1.322';

    public const CLAUDE_CODE_IDENTITY = "You are Claude Code, Anthropic's official CLI for Claude.";

    /**
     * Whether a credential is a Claude subscription token and not an API key.
     *
     * @since 1.0.0
     *
     * @param string $credential API key or token.
     * @return bool
     */
    public static function isOAuthToken(string $credential): bool
    {
        return 0 === strpos($credential, self::OAUTH_TOKEN_PREFIX);
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    public function authenticateRequest(Request $request): Request
    {
        // Anthropic requires this header to be set for all requests.
        $request = $request->withHeader('anthropic-version', self::ANTHROPIC_API_VERSION);

        if (!self::isOAuthToken($this->apiKey)) {
            // Add the API key to the request headers.
            return $request->withHeader('x-api-key', $this->apiKey);
        }

        // Claude subscription OAuth requests require the same client identity headers as Claude Code.
        $defaults = [
            'accept' => 'application/json',
            'anthropic-dangerous-direct-browser-access' => 'true',
            'user-agent' => 'claude-cli/' . self::CLAUDE_CODE_VERSION,
            'x-app' => 'cli',
        ];
        foreach ($defaults as $name => $value) {
            if (!$request->hasHeader($name)) {
                $request = $request->withHeader($name, $value);
            }
        }

        // Keep any beta flags the request already has, such as structured outputs or skills.
        $betas = [];
        foreach ($request->getHeader('anthropic-beta') ?? [] as $line) {
            foreach (explode(',', $line) as $beta) {
                $beta = trim($beta);
                if ('' !== $beta) {
                    $betas[] = $beta;
                }
            }
        }
        foreach ([self::CLAUDE_CODE_BETA, self::OAUTH_BETA] as $oauthBeta) {
            if (!in_array($oauthBeta, $betas, true)) {
                $betas[] = $oauthBeta;
            }
        }

        return $request
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('anthropic-beta', implode(',', $betas));
    }
}
