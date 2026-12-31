// Cliente mínimo do Aut2x para Node.js 18+ (usa o fetch nativo, sem dependências).
//
// RODA SÓ NO SERVIDOR. A chave da aplicação nunca pode ir para o navegador:
// quem tivesse a chave poderia testar senhas dos seus usuários à vontade.
//
// Configurações (variáveis de ambiente):
//   AUT2X_URL  endereço da instalação, sem barra no fim (ex.: https://seu-dominio.com/aut2x)
//   AUT2X_KEY  chave de API da SUA aplicação (a2x_ + 40 caracteres)

/**
 * Confere usuário e senha no Aut2x.
 * @returns {Promise<{ok: boolean, erro: string|null, usuario: string|null, permissoes: string[], status: number}>}
 *   ok=true  -> login aprovado; "usuario" traz o nome normalizado (minúsculas) e
 *               "permissoes", o que o administrador liberou para ele (pode ser vazia).
 *   ok=false -> "erro": credenciais_invalidas, muitas_tentativas,
 *               chave_invalida (configuração da SUA aplicação) ou indisponivel.
 */
export async function aut2xLogin(usuario, senha) {
  const base = (process.env.AUT2X_URL || '').replace(/\/+$/, '');
  const chave = process.env.AUT2X_KEY || '';
  if (!base || !chave) {
    throw new Error('Configure AUT2X_URL e AUT2X_KEY no servidor.');
  }

  let resp;
  try {
    resp = await fetch(`${base}/v1/login`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Aut2x-Key': chave,
      },
      body: JSON.stringify({ usuario: String(usuario ?? ''), senha: String(senha ?? '') }),
      signal: AbortSignal.timeout(10_000), // 10 segundos
    });
  } catch (e) {
    console.error('Aut2x inacessível:', e.message);
    return { ok: false, erro: 'indisponivel', usuario: null, permissoes: [], status: 0 };
  }

  let dados = null;
  try {
    dados = await resp.json();
  } catch {
    console.error(`Aut2x respondeu algo que não é JSON (HTTP ${resp.status}).`);
    return { ok: false, erro: 'indisponivel', usuario: null, permissoes: [], status: resp.status };
  }

  // Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
  if (resp.status === 200 && dados?.ok === true) {
    return { ok: true, erro: null, usuario: dados.usuario, permissoes: dados.permissoes ?? [], email: dados.email ?? null, status: 200 };
  }

  let erro = typeof dados?.erro === 'string' ? dados.erro : 'indisponivel';
  if (resp.status >= 500) erro = 'indisponivel';
  if (erro === 'chave_invalida' || erro === 'indisponivel') {
    console.error(`Aut2x: ${erro} (HTTP ${resp.status}). Confira AUT2X_URL, AUT2X_KEY e se a aplicação está ativa no painel.`);
  }
  return { ok: false, erro, usuario: null, permissoes: [], status: resp.status };
}

/** Mensagem para mostrar na tela de login, a partir do código de erro. */
export function aut2xMensagem(erro) {
  switch (erro) {
    case 'credenciais_invalidas':
      return 'Usuário ou senha incorretos.';
    case 'muitas_tentativas':
      return 'Muitas tentativas seguidas. Aguarde 15 minutos e tente de novo.';
    default:
      return 'Não foi possível entrar agora. Tente de novo em instantes.';
  }
}
