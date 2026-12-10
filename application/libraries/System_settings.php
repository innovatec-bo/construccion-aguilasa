<?php
defined('BASEPATH') OR exit('No direct script access allowed');

use GuzzleHttp\Client;

class System_settings
{
    private const CACHE_KEY = 'system_v2_settings';
    private const BACKUP_KEY = 'system_v2_settings_backup';

    private static ?array $settings = null;
    private $ci;

    public function __construct()
    {
        $this->ci =& get_instance();
        $this->loadSettings();
    }

    private function loadSettings(): void
    {
        // 1. Si ya se cargó en la memoria durante la petición actual, no hacer nada
        if (self::$settings !== null) {
            return;
        }

        // 2. Intentar cargar desde la caché de archivos de CodeIgniter
        $this->ci->load->driver('cache', ['adapter' => 'file', 'backup' => 'dummy']);
        $cached = $this->ci->cache->get(self::CACHE_KEY);

        if ($cached && is_array($cached)) {
            self::$settings = $cached;
            return;
        }

        // 3. Si no está en caché, consultar la API de Laravel
        try {
            $client = new Client([
                'base_uri' => rtrim(getenv('SYSTEM_V2_URL'), '/') . '/',
                'timeout'  => 3.0,
            ]);

            $apiResponse = $client->request('GET', 'api/v1/settings');
            $body = json_decode($apiResponse->getBody()->getContents(), true);

            if (empty($body['data'])) {
                throw new \RuntimeException('Respuesta sin datos');
            }
            self::$settings = $body['data'];

            // Caché corta y una copia de respaldo por 30 días
            $this->ci->cache->save(self::CACHE_KEY, self::$settings, 20);
            $this->ci->cache->save(self::BACKUP_KEY, self::$settings, 2592000);

        } catch (\Exception $e) {
            $errorMessage = 'Error quering system settings: ' . $e->getMessage();
            log_message('error', $errorMessage);

            $backup = $this->ci->cache->get(self::BACKUP_KEY);
            if (!$backup || !is_array($backup)) {
                exit($errorMessage);
            }
            self::$settings = $backup;
        }
    }

    public function getAppLogoUrl(): ?string
    {
        return self::$settings['system']['app_logo_url'] ?? null;
    }

    public function getFaviconUrl(): ?string
    {
        return self::$settings['system']['favicon_url'] ?? null;
    }

    public function getDocumentLogoUrl(): ?string
    {
        return self::$settings['system']['document_logo_url'] ?? null;
    }

    public function getDocumentLogoRealPath(): ?string
    {
        return self::$settings['system']['document_logo_real_path'] ?? null;
    }

    public function getPinMarkerUrl(): ?string
    {
        return self::$settings['system']['pin_marker_url'] ?? null;
    }

    public function getEnableManualApprovementForConciliations(): bool
    {
        return self::$settings['status_management']['enable_manual_approvement_for_conciliations'];
    }

    public function getNoPendingMaterialsInCreForAsBuilt(): bool
    {
        return self::$settings['status_management']['no_pending_materials_in_cre_for_as_built'];
    }

    public function getEmailFooterText(): string
    {
        return self::$settings['system']['email_footer_text'] ?? 'System.Admin';
    }

    public function isDetailedTreeTrimmingEnabled(): bool
    {
        return self::$settings['system']['enable_detailed_tree_trimming'];
    }

    /* ---------------------------------------------------------------------
     | Correos
     * ------------------------------------------------------------------- */

    private function emails(string $key): array
    {
        return self::$settings['emails'][$key] ?? [];
    }

    /** @return array{to: string[], cc: string[]} */
    public function getRecipients(string $notification): array
    {
        $recipients = $this->emails('notifications')[$notification] ?? [];
        if (empty($recipients['to']) && empty($recipients['cc'])) {
            log_message('error', 'Notificacion sin destinatarios configurados: ' . $notification);
        }
        return ['to' => $recipients['to'] ?? [], 'cc' => $recipients['cc'] ?? []];
    }

    public function getCreSupervisors(string $fiscalEmail): array
    {
        $supervisors = [];
        foreach ($this->emails('cre_groups') as $group) {
            if (in_array($fiscalEmail, $group['fiscals'], true)) {
                $supervisors = array_merge($supervisors, $group['supervisors']);
            }
        }
        return array_values(array_unique($supervisors));
    }

    public function applyCreRules(array $cc, string $fiscalEmail, string $status): array
    {
        foreach ($this->emails('cre_rules') as $rule) {
            $applies = in_array($fiscalEmail, $rule['if_fiscal'], true)
                || array_intersect($rule['if_in_cc'], $cc);

            if (!$applies) {
                continue;
            }
            $cc = in_array($status, $rule['statuses'], true)
                ? array_merge($cc, $rule['cc'])
                : array_diff($cc, $rule['cc']);
        }
        return array_values(array_unique($cc));
    }

    public function getReplacement(string $email): ?array
    {
        foreach ($this->emails('replacements') as $replacement) {
            if ($replacement['from'] === $email) {
                return $replacement;
            }
        }
        return null;
    }

    public function canSeeBudget(string $email): bool
    {
        return in_array($email, $this->emails('cre_budget_viewers'), true);
    }

    public function canAccessSystemV2(string $email): bool
    {
        return in_array($email, $this->emails('system_v2_access'), true);
    }

    public function getName(string $key): string
    {
        return (string) ($this->emails('names')[$key] ?? '');
    }

    public function all(): array
    {
        return self::$settings ?? [];
    }
}