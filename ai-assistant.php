<?php
namespace Grav\Plugin;

use Grav\Common\Plugin;
use Grav\Common\Page\Page;

class AiAssistantPlugin extends Plugin
{
    public static function getSubscribedEvents(): array
    {
        return [
            'onPluginsInitialized' => ['onPluginsInitialized', 0],
            'onAssetsInitialized'  => ['onAssetsInitialized', 0],
            'onPagesInitialized'   => ['onPagesInitialized', 100000],
            'onAdminTwigTemplatePaths' => ['onAdminTwigTemplatePaths', 0],
            'onTwigTemplatePaths'      => ['onTwigTemplatePaths', 0],
        ];
    }

    public function onPluginsInitialized(): void
    {
        if (!$this->isAdmin()) {
            return;
        }
    }

    public function onAdminTwigTemplatePaths(): void
    {
        $this->grav['twig']->twig_paths[] = __DIR__;
    }

    public function onTwigTemplatePaths(): void
    {
        $this->grav['twig']->twig_paths[] = __DIR__;
    }

    public function onAssetsInitialized(): void
    {
        if (!$this->isAdmin()) return;

        $assets = $this->grav['assets'];
        $debug  = (bool)$this->config->get('plugins.ai-assistant.debug', false);

        // Expose debug flag BEFORE our JS runs
        $inline = '(function(){'
               . 'window.GravAdmin = window.GravAdmin || {};'
               . 'GravAdmin.config = GravAdmin.config || {};'
               . 'window.AiAssistDebug = ' . ($debug ? 'true' : 'false') . ';'
               . 'GravAdmin.config.ai_assist_debug = window.AiAssistDebug;'
               . '})();';
        // Note: no asset key -> ensures it’s not deduped away
        $assets->addInlineJs($inline, ['group' => 'head', 'priority' => 5]);

        // Force debug panel visible when debug is ON
        if ($debug) {
            $assets->addInlineCss(
                '.ai-debug{display:block !important;}'
              . '.ai-debug .ai-debug-log{display:block !important;max-height:180px;overflow:auto;}',
                null,
                'ai-assistant-debug-css'
            );
        }

        // Load our JS
        $assets->addJs('plugin://ai-assistant/js/ai-actions.js', [
            'group'    => 'bottom',
            'loading'  => 'defer',
            'priority' => 10
        ]);
    }

    /**
     * Admin endpoint:
     *   GET /<locale?>/<admin-route>/ai-assistant
     *   ?type=readingtime|description|keywords|lead
     *   &route=<page-route>
     *   &admin-nonce=<nonce>
     */
    public function onPagesInitialized(): void
    {
        if (!$this->isAdmin()) return;


// --- System instructions (from config) ---
$systemRaw = (string)($this->config->get('plugins.ai-assistant.prompt_system_instructions') ?? '');
$system = trim($systemRaw);

// If admin typed literal "\n" sequences, convert them to real newlines
if (strpos($system, '\\n') !== false || strpos($system, '\\r\\n') !== false) {
    $system = str_replace(["\\r\\n", "\\n"], PHP_EOL, $system);
}
// Strip accidental wrapping quotes
$system = trim($system, "\"' \t\n\r\0\x0B");
if ($system === '') {
    $system = 'Jsi užitečný SEO asistent. Odpovídej stručně a čistě.'; // safe fallback
}





        $grav   = $this->grav;
        $uri    = $grav['uri'];
        $logger = $grav['log'];
        $user   = $grav['user'] ?? null;
        $admin  = $grav['admin'] ?? null;

        $debug  = (bool)$this->config->get('plugins.ai-assistant.debug', false);

        // Support localized admin route (e.g., /cs/admin)
        $adminRoute = (string)($grav['config']->get('plugins.admin.route') ?: 'admin');
        $adminSlug  = trim($adminRoute, '/');
        $path       = rtrim($uri->path(), '/');

        if (!preg_match('#/' . preg_quote($adminSlug, '#') . '/ai-assistant$#', $path)) {
            return; // not our endpoint
        }

        // Security
        if (!$user || !$user->authenticated || !$user->authorize('admin.login')) {
            if ($debug) $logger->warning('[AI-ASSIST] Unauthorized', ['path' => $path, 'ip' => $uri->ip()]);
            $this->jsonOut(['error' => 'Unauthorized']); return;
        }

        $nonce = (string)($uri->query('admin-nonce') ?? '');
        if ($admin && method_exists($admin, 'validateNonce') && !$admin->validateNonce($nonce)) {
            if ($debug) $logger->warning('[AI-ASSIST] Invalid nonce', ['nonce' => $nonce]);
            $this->jsonOut(['error' => 'Invalid Security Token']); return;
        }

        $t0         = microtime(true);
        $type       = (string)($uri->query('type') ?? 'readingtime');
        $routeParam = (string)($uri->query('route') ?? '');
        $route      = $routeParam !== '' ? $routeParam : ($admin ? ($admin->route ?? '') : '');
        if ($route !== '' && $route[0] !== '/') $route = '/' . $route;

        if ($debug) {
            $logger->notice('[AI-ASSIST] Request', [
                'type'  => $type,
                'route' => $route,
                'ip'    => $uri->ip(),
            ]);
        }

        // -------- Locate page in Admin context --------
        $pages = $grav['pages'];
        $page  = null;

        if ($admin && method_exists($admin, 'page')) {
            try {
                $page = $admin->page(true);
                if ($debug && $page) $logger->notice('[AI-ASSIST] Admin->page()', ['route' => $page->route(), 'title' => $page->title()]);
            } catch (\Throwable $e) {
                if ($debug) $logger->warning('[AI-ASSIST] Admin->page() threw', ['error' => $e->getMessage()]);
            }
        }
        if ((!$page || ($route && $page->route() !== $route)) && $admin && method_exists($admin, 'getPage')) {
            try {
                $candidate = $admin->getPage($route ?: null);
                if ($candidate) {
                    $page = $candidate;
                    if ($debug) $logger->notice('[AI-ASSIST] Admin->getPage()', ['route' => $page->route(), 'title' => $page->title()]);
                }
            } catch (\Throwable $e) {
                if ($debug) $logger->warning('[AI-ASSIST] Admin->getPage() threw', ['error' => $e->getMessage()]);
            }
        }
        if (!$page && $route) {
            try {
                $dispatched = $pages->dispatch($route, true);
                if ($dispatched) {
                    $page = $dispatched;
                    if ($debug) $logger->notice('[AI-ASSIST] Pages->dispatch()', ['route' => $page->route(), 'title' => $page->title()]);
                }
            } catch (\Throwable $e) {
                if ($debug) $logger->warning('[AI-ASSIST] Pages->dispatch() threw', ['error' => $e->getMessage()]);
            }
        }
        if (!$page && $route) {
            if ($debug) $logger->warning('[AI-ASSIST] Filesystem scan', ['route' => $route]);
            $rel = trim($route, '/');
            $segments = explode('/', $rel);
            $base = rtrim($grav['locator']->findResource('page://', true, true), '/'); // /user/pages

            $patternParts = [];
            foreach ($segments as $seg) {
                $patternParts[] = '([0-9]{2}\.)?' . preg_quote($seg, '#');
            }
            $pattern = '#^' . $base . '/' . implode('/', $patternParts) . '(/)?$#i';

            $pagePath = null;
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($rii as $file) {
                if (!$file->isDir()) continue;
                $p = $file->getPathname();
                if (preg_match($pattern, $p)) { $pagePath = $p; break; }
            }

            if ($pagePath) {
                try {
                    $page = new Page();
                    $page->init(new \SplFileInfo($pagePath . '/'), $grav);
                    if ($debug) $logger->notice('[AI-ASSIST] Page from FS', ['route' => $page->route(), 'title' => $page->title()]);
                } catch (\Throwable $e) {
                    $logger->error('[AI-ASSIST] FS init failed', ['error' => $e->getMessage()]);
                }
            } else {
                $logger->error('[AI-ASSIST] FS path not found', ['route' => $route]);
            }
        }

        if (!$page) { $this->jsonOut(['error' => 'Page not found']); return; }
        // -------- end locate page --------

        // Content
        $raw     = $page->rawMarkdown();
        $content = $raw !== '' ? $raw : ($page->content() ?: '');
        $words   = str_word_count(strip_tags($content));

        // Local: reading time
        if ($type === 'readingtime') {
            $readingWpm = (int)($this->config->get('plugins.ai-assistant.reading_wpm') ?? 220);
            $payload = ['readingtime' => max(1, (int)ceil($words / max(120, $readingWpm)))];
            if ($debug) {
                $payload['debug'] = [
                    'route'      => $route,
                    'words'      => $words,
                    'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
                    'source'     => 'php'
                ];
            }
            $this->jsonOut($payload); return;
        }

        // --- OpenAI key (preserve across empty saves) ---
        $apiKey = $this->config->get('plugins.ai-assistant.openai_api_key');
        if ($apiKey === '') { $this->jsonOut(['error' => 'Missing OpenAI API key']); return; }

        $cfgKey = trim((string)($this->config->get('plugins.ai-assistant.openai_api_key') ?? ''));
        if ($cfgKey !== '') { $this->persistApiKey($cfgKey); $apiKey = $cfgKey; }

        $baseUrl = rtrim((string)($this->config->get('plugins.ai-assistant.openai_base_url') ?: 'https://api.openai.com'), '/');
        $model   = (string)($this->config->get('plugins.ai-assistant.model') ?: 'gpt-4o-mini');
        $temp    = (float)($this->config->get('plugins.ai-assistant.temperature') ?? 0.2);
        $maxTok  = (int)($this->config->get('plugins.ai-assistant.max_tokens') ?? 220);

        // Prompts
        if ($type === 'description') {
			$promptTemplate = $this->config->get('plugins.ai-assistant.prompt_description'); // example
			$finalPrompt = str_replace('{content}', $content, $promptTemplate);

			$result = $this->callOpenAIChat($baseUrl, $apiKey, $model, $temp, $maxTok, $finalPrompt, $debug, $system);

            if (isset($result['error'])) { $this->jsonOut(['error' => $result['error']]); return; }
            $text = trim((string)($result['text'] ?? ''));
            $out  = ['result' => $text];

            if ($debug) $out['debug'] = [
                'route'      => $route, 'model' => $model,
                'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
                'source'     => 'openai'
            ];
            $this->jsonOut($out); return;
        }

        if ($type === 'keywords') {
			$promptTemplate = $this->config->get('plugins.ai-assistant.prompt_keywords'); // example
			$finalPrompt = str_replace('{content}', $content, $promptTemplate);


			$result = $this->callOpenAIChat($baseUrl, $apiKey, $model, $temp, $maxTok, $finalPrompt, $debug, $system);

            if (isset($result['error'])) { $this->jsonOut(['error' => $result['error']]); return; }
            $text = trim((string)($result['text'] ?? ''));
            $csv  = preg_replace('/\s*[\r\n]+\s*/', ', ', $text);
            $csv  = preg_replace('/\s*,\s*,+/', ', ', $csv);
            $csv  = trim($csv, " ,\t\n\r\0\x0B");
            $out  = ['keywords' => $csv];

            if ($debug) $out['debug'] = [
                'route'      => $route, 'model' => $model,
                'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
                'source'     => 'openai'
            ];
            $this->jsonOut($out); return;
        }

        if ($type === 'lead') {
			$promptTemplate = $this->config->get('plugins.ai-assistant.prompt_lead'); // example
			$finalPrompt = str_replace('{content}', $content, $promptTemplate);

            $leadMaxTok = max(500, (int)($this->config->get('plugins.ai-assistant.max_tokens') ?? 220));

			$res = $this->callOpenAIChat($baseUrl, $apiKey, $model, 0.3, $leadMaxTok, $finalPrompt, $debug, $system);

            if (isset($res['error'])) { $this->jsonOut(['error' => $res['error']]); return; }

            $this->jsonOut([
                'lead' => trim((string)$res['text']),
                'debug' => $debug ? [
                    'route'      => $route,
                    'model'      => $model,
                    'elapsed_ms' => (int)round((microtime(true) - $t0) * 1000),
                    'source'     => 'openai'
                ] : null
            ]); return;
        }

        $this->jsonOut(['error' => 'Unknown type']); return;
    }

    // ---- API key helpers ----
    private function resolveApiKey(): string
    {
        $cfg = trim((string)($this->config->get('plugins.ai-assistant.openai_api_key') ?? ''));
        if ($cfg !== '') return $cfg;

        $path = $this->getKeyPath();
        if (is_file($path)) {
            $key = trim((string)@file_get_contents($path));
            return $key ?: '';
        }
        return '';
    }

    private function persistApiKey(string $key): void
    {
        $key = trim($key);
        if ($key === '') return;
        $path = $this->getKeyPath();
        $dir  = dirname($path);
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        @file_put_contents($path, $key);
        @chmod($path, 0640);
    }

    private function getKeyPath(): string
    {
        $dataDir = rtrim($this->grav['locator']->findResource('user://data', true, true), '/');
        return $dataDir . '/ai-assistant/secret.key';
    }

    /**
     * OpenAI chat call with optional system prompt.
     * Returns ['text' => '...'] or ['error' => '...'].
     */
    private function callOpenAIChat(
        string $baseUrl,
        string $apiKey,
        string $model,
        float $temperature,
        int $maxTokens,
        string $prompt,
        bool $debug,
        ?string $system = null
    ): array {
        $logger = $this->grav['log'];
        $apiKey = trim($apiKey);

        $endpoint = rtrim($baseUrl, '/') . '/v1/chat/completions';
		
        $payload = [
            'model'       => $model,
            'messages'    => [
                ['role' => 'system', 'content' => $system ?: 'Jsi užitečný SEO asistent. Odpovídej stručně a čistě.'],
                ['role' => 'user',   'content' => $prompt],
            ],
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ];

        if ($debug) {
            $masked = (strlen($apiKey) >= 8) ? (substr($apiKey, 0, 6) . '...' . substr($apiKey, -4)) : 'too-short';
            $logger->notice('[AI-ASSIST] OpenAI request', [
                'endpoint'        => $endpoint,
                'model'           => $model,
                'prompt_len'      => mb_strlen($prompt ?? '', 'UTF-8'),
                'api_key_masked'  => $masked,
                'payload_preview' => mb_substr(json_encode($payload, JSON_UNESCAPED_UNICODE), 0, 400),
            ]);
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_TIMEOUT        => 45,
        ]);

        $raw  = curl_exec($ch);
        $err  = curl_error($ch) ?: null;
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($debug) {
            $logger->notice('[AI-ASSIST] OpenAI response', [
                'status'       => $code,
                'curl_error'   => $err,
                'body_preview' => mb_substr((string)$raw, 0, 1000),
            ]);
        }

        if ($err)                        return ['error' => 'cURL error: ' . $err];
        if ($code === 401)               return ['error' => 'HTTP status 401 (invalid_api_key?)'];
        if ($code < 200 || $code >= 300) return ['error' => 'HTTP status ' . $code];

        $resp = json_decode((string)$raw, true);
        if (!is_array($resp))            return ['error' => 'Invalid JSON from OpenAI'];

        $text = trim((string)($resp['choices'][0]['message']['content'] ?? ''));
        if ($text === '')                return ['error' => 'Empty response from OpenAI'];

        return ['text' => $text];
    }

    private function jsonOut(array $payload): void
    {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header_remove();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
