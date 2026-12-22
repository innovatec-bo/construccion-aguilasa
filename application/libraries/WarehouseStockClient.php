<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * WarehouseStockClient
 *
 * Pregunta a la version 2 si un movimiento de almacen se puede guardar sin dejar el stock en negativo
 * ("no inventarse materiales"). la version 2 es la unica fuente de las reglas de saldo.
 *
 * A diferencia de WorkflowSyncNotifier, aqui el fallo NO es silencioso: si la version 2 no responde,
 * check() devuelve ok = false con 'error', y quien llama debe impedir el movimiento (no se puede
 * garantizar el stock sin consultarlo).
 *
 * Uso (antes de guardar un movimiento nuevo, una edicion o una baja):
 *   $result = WarehouseStockClient::check($summaryTypeId, $lines, $replacesSummaryId);
 *   if (!$result['ok'])
 *       // mostrar WarehouseStockClient::message($result) y no guardar
 *
 * $lines: [['material_id' => 12, 'status_id' => 1, 'quantity' => 5], ...]
 *         (en una baja: array vacio y $replacesSummaryId = id del documento, con su tipo en $summaryTypeId)
 *
 * Ubicacion sugerida: application/libraries/WarehouseStockClient.php
 */
class WarehouseStockClient
{
    const TIMEOUT = 10;

    /**
     * @param int $summaryTypeId
     * @param array $lines
     * @param int|null $replacesSummaryId
     * @return array ['ok' => bool, 'shortages' => array, 'error' => string|null]
     */
    public static function check(int $summaryTypeId, array $lines, ?int $replacesSummaryId = null) : array
    {
        $apiUrl = self::_getBaseUrl() . '/warehouse/stock/check';
        $payload = json_encode([
            'summary_type_id'     => $summaryTypeId,
            'lines'               => array_values($lines),
            'replaces_summary_id' => $replacesSummaryId,
        ]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $apiUrl,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
            ],
        ]);

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        $json = $responseBody ? json_decode($responseBody, true) : null;
        // BaseApiController envuelve el resultado en 'data'; si no, se toma la raiz
        $data = is_array($json) ? (isset($json['data']) && is_array($json['data']) ? $json['data'] : $json) : null;

        if ($curlError || $httpCode !== 200 || !is_array($data) || !array_key_exists('ok', $data))
        {
            $reason = $curlError ?: "HTTP {$httpCode}: " . mb_substr((string)$responseBody, 0, 300);
            log_message('error', "[WarehouseStockClient] FAILED — could not validate stock on version 2. Reason: {$reason}. URL: {$apiUrl}");
            return ['ok' => false, 'shortages' => [], 'error' => 'No se pudo validar el stock en la version 2: ' . $reason];
        }

        return [
            'ok'        => (bool)$data['ok'],
            'shortages' => isset($data['shortages']) && is_array($data['shortages']) ? $data['shortages'] : [],
            'error'     => null,
        ];
    }

    /**
     * Texto para mostrar al usuario cuando check() devolvio ok = false.
     *
     * @param array $result
     * @return string
     */
    public static function message(array $result) : string
    {
        if (!empty($result['error']))
        {
            return $result['error'];
        }

        $lines = [];
        foreach ($result['shortages'] as $s)
        {
            $lines[] = sprintf(
                '(%s) %s [%s]: se piden %s y en el almacen hay %s.',
                $s['material_code'] ?? $s['material_id'],
                $s['material_description'] ?? '',
                $s['status_code'] ?? $s['status_id'],
                $s['requested'],
                $s['available']
            );
        }
        return "No hay material suficiente en el almacen:\n" . implode("\n", $lines);
    }

    /**
     * Stock general del almacen (todos los proyectos) por material y estado.
     *
     * @param int[] $materialIds
     * @return array ['ok' => bool, 'balances' => [['material_id' => int, 'status_id' => int, 'balance' => float], ...], 'error' => string|null]
     */
    public static function stock(array $materialIds) : array
    {
        $materialIds = array_values(array_unique(array_filter(array_map('intval', $materialIds))));
        if (empty($materialIds))
        {
            return ['ok' => true, 'balances' => [], 'error' => null];
        }

        $apiUrl = self::_getBaseUrl() . '/warehouse/stock?material_ids=' . implode(',', $materialIds);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        $json = $responseBody ? json_decode($responseBody, true) : null;
        $data = null;
        if (is_array($json))
        {
            // BaseApiController envuelve el resultado en 'data'; si no, se toma la lista de la raiz
            $data = array_key_exists('data', $json) ? $json['data'] : (isset($json[0]) ? $json : []);
        }

        if ($curlError || $httpCode !== 200 || !is_array($data))
        {
            $reason = $curlError ?: "HTTP {$httpCode}: " . mb_substr((string)$responseBody, 0, 300);
            log_message('error', "[WarehouseStockClient] FAILED — could not read stock from version 2. Reason: {$reason}. URL: {$apiUrl}");
            return ['ok' => false, 'balances' => [], 'error' => 'No se pudo consultar el stock en la version 2: ' . $reason];
        }

        return ['ok' => true, 'balances' => $data, 'error' => null];
    }

    private static function _getBaseUrl() : string
    {
        $baseUrl = getenv('SYSTEM_V2_URL') ?: '';
        return rtrim($baseUrl, '/') . '/api/v1';
    }
}