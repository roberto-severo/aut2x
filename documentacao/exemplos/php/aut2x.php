<?php
/**
 * Cliente mínimo do Aut2x para PHP 8+ (usa a extensão curl, que já vem na maioria das hospedagens).
 *
 * Lê duas configurações do servidor:
 *   AUT2X_URL  endereço da instalação do Aut2x, sem barra no fim (ex.: https://seu-dominio.com/aut2x)
 *   AUT2X_KEY  chave de API da SUA aplicação (a2x_ + 40 caracteres)
 *
 * Nunca escreva a chave neste arquivo: ela vem do ambiente ou de um config fora da pasta pública.
 */

declare(strict_types=1);

/**
 * Confere usuário e senha no Aut2x.
 *
 * @return array{ok: bool, erro: ?string, usuario: ?string, permissoes: list<string>, status: int}
 *   ok=true  -> login aprovado; "usuario" traz o nome normalizado (minúsculas)
 *               e "permissoes", o que o administrador liberou para ele (pode ser uma lista vazia).
 *   ok=false -> "erro" diz o motivo: credenciais_invalidas, muitas_tentativas,
 *               chave_invalida (problema de configuração da SUA aplicação) ou
 *               indisponivel (Aut2x fora do ar, rede, resposta inesperada).
 */
function aut2x_login(string $usuario, string $senha): array
{
    $base  = rtrim((string) getenv('AUT2X_URL'), '/');
    $chave = (string) getenv('AUT2X_KEY');
    if ($base === '' || $chave === '') {
        throw new RuntimeException('Configure AUT2X_URL e AUT2X_KEY no servidor.');
    }

    $ch = curl_init($base . '/v1/login');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,   // segundos para conectar
        CURLOPT_TIMEOUT        => 10,  // segundos no total
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Aut2x-Key: ' . $chave,
        ],
        CURLOPT_POSTFIELDS     => json_encode(['usuario' => $usuario, 'senha' => $senha]),
    ]);

    $corpo  = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    if ($corpo === false) {
        error_log('Aut2x inacessível: ' . curl_error($ch));
        return ['ok' => false, 'erro' => 'indisponivel', 'usuario' => null, 'permissoes' => [], 'status' => 0];
    }

    $dados = json_decode((string) $corpo, true);
    if (!is_array($dados)) {
        error_log("Aut2x respondeu algo que não é JSON (HTTP $status).");
        return ['ok' => false, 'erro' => 'indisponivel', 'usuario' => null, 'permissoes' => [], 'status' => $status];
    }

    // Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
    if ($status === 200 && ($dados['ok'] ?? false) === true) {
        return ['ok' => true, 'erro' => null, 'usuario' => (string) $dados['usuario'], 'permissoes' => (array) ($dados['permissoes'] ?? []), 'email' => $dados['email'] ?? null, 'status' => 200];
    }

    $erro = is_string($dados['erro'] ?? null) ? $dados['erro'] : 'indisponivel';
    if ($status >= 500) {
        $erro = 'indisponivel';
    }
    if ($erro === 'chave_invalida' || $erro === 'indisponivel') {
        error_log("Aut2x: $erro (HTTP $status). Confira AUT2X_URL, AUT2X_KEY e se a aplicação está ativa no painel.");
    }
    return ['ok' => false, 'erro' => $erro, 'usuario' => null, 'permissoes' => [], 'status' => $status];
}

/** Mensagem para mostrar na tela de login, a partir do código de erro. */
function aut2x_mensagem(?string $erro): string
{
    return match ($erro) {
        'credenciais_invalidas' => 'Usuário ou senha incorretos.',
        'muitas_tentativas'     => 'Muitas tentativas seguidas. Aguarde 15 minutos e tente de novo.',
        default                 => 'Não foi possível entrar agora. Tente de novo em instantes.',
    };
}
