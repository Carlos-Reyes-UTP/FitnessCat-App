<?php

namespace App\Modules\Membresias\Services;

use JsonException;

/**
 * Firma y verifica claves de licencia locales usando Ed25519 (ext-sodium)
 * sin requerir conexión a internet en la instalación del gimnasio.
 */
class LicenciaFirmaService
{
    private const PREFIJO = 'FC1';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function firmar(array $payload): string
    {
        if (config('fitnesscat.modalidad') !== 'nube') {
            throw new \InvalidArgumentException('La emisión solo está disponible en la central.');
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $privada = $this->clavePrivada();
        if (! hash_equals($this->clavePublica(), sodium_crypto_sign_publickey_from_secretkey($privada))) {
            throw new \InvalidArgumentException('Las claves de emisión y verificación no corresponden.');
        }
        $firma = sodium_crypto_sign_detached($json, $privada);

        return self::PREFIJO.'.'.$this->b64UrlEncode($json).'.'.$this->b64UrlEncode($firma);
    }

    /**
     * @return array{valida: true, payload: array<string, mixed>}|array{valida: false, error: string}
     */
    public function verificar(string $token): array
    {
        $limpio = preg_replace('/\s+/', '', trim($token)) ?? '';
        $partes = explode('.', $limpio);

        if (count($partes) !== 3 || $partes[0] !== self::PREFIJO) {
            return ['valida' => false, 'error' => 'Formato de clave de licencia inválido.'];
        }

        $json = $this->b64UrlDecode($partes[1]);
        $firma = $this->b64UrlDecode($partes[2]);

        if ($json === null || $firma === null || strlen($firma) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['valida' => false, 'error' => 'La clave de licencia está corrupta o incompleta.'];
        }

        try {
            $publica = $this->clavePublica();
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return ['valida' => false, 'error' => $e->getMessage()];
        }
        if (! sodium_crypto_sign_verify_detached($firma, $json, $publica)) {
            return ['valida' => false, 'error' => 'La firma digital de la licencia no es válida.'];
        }

        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['valida' => false, 'error' => 'No se pudo leer el contenido de la licencia.'];
        }

        if (! is_array($payload) || ! $this->tieneCamposMinimos($payload)) {
            return ['valida' => false, 'error' => 'La licencia no contiene los campos requeridos.'];
        }

        return ['valida' => true, 'payload' => $payload];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function tieneCamposMinimos(array $payload): bool
    {
        $tieneOrg = ! empty($payload['organizacion_identificador']) || ! empty($payload['organizacion_id']);
        $tieneFunciones = isset($payload['funciones']) && is_array($payload['funciones']);

        return $tieneOrg
            && ! empty($payload['identificador_instalacion'])
            && is_string($payload['identificador_instalacion'])
            && is_int($payload['numero_version'] ?? null) && $payload['numero_version'] > 0
            && ! empty($payload['nivel'])
            && $tieneFunciones
            && array_is_list($payload['funciones'])
            && count(array_filter($payload['funciones'], 'is_string')) === count($payload['funciones'])
            && is_string($payload['expira_en'] ?? null)
            && ($fecha = \DateTimeImmutable::createFromFormat('!Y-m-d', $payload['expira_en'])) && $fecha->format('Y-m-d') === $payload['expira_en'];
    }

    private function clavePublica(): string
    {
        $configurada = config('fitnesscat.licencia_clave_publica');

        if (is_string($configurada) && trim($configurada) !== '') {
            $decodificada = base64_decode(trim($configurada), true);
            if ($decodificada === false || strlen($decodificada) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                throw new \InvalidArgumentException('La clave pública Ed25519 configurada no es válida.');
            }

            return $decodificada;
        }

        return sodium_crypto_sign_publickey($this->parDerivadoDesarrollo());
    }

    private function clavePrivada(): string
    {
        $configurada = config('fitnesscat.licencia_clave_privada');

        if (is_string($configurada) && trim($configurada) !== '') {
            $decodificada = base64_decode(trim($configurada), true);
            if ($decodificada === false || strlen($decodificada) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                throw new \InvalidArgumentException('La clave privada Ed25519 configurada no es válida.');
            }

            return $decodificada;
        }

        return sodium_crypto_sign_secretkey($this->parDerivadoDesarrollo());
    }

    private function parDerivadoDesarrollo(): string
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \InvalidArgumentException('Configura las claves Ed25519 del servicio de licencias.');
        }
        $semillaBase = (string) config('app.key', 'fitnesscat-dev-key');
        $seed = hash('sha256', 'fitnesscat-licencia|'.$semillaBase, true);

        return sodium_crypto_sign_seed_keypair($seed);
    }

    private function b64UrlEncode(string $binario): string
    {
        return rtrim(strtr(base64_encode($binario), '+/', '-_'), '=');
    }

    private function b64UrlDecode(string $valor): ?string
    {
        $b64 = strtr($valor, '-_', '+/');
        $padding = strlen($b64) % 4;
        if ($padding > 0) {
            $b64 .= str_repeat('=', 4 - $padding);
        }

        $decodificado = base64_decode($b64, true);

        return $decodificado === false ? null : $decodificado;
    }
}
