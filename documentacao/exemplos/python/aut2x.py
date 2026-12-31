"""Cliente mínimo do Aut2x para Python 3.8+ (usa a biblioteca requests).

Serve para qualquer framework: Flask, Django, FastAPI, scripts etc.

Configurações (variáveis de ambiente):
  AUT2X_URL  endereço da instalação, sem barra no fim (ex.: https://seu-dominio.com/aut2x)
  AUT2X_KEY  chave de API da SUA aplicação (a2x_ + 40 caracteres)
"""

import logging
import os

import requests

log = logging.getLogger("aut2x")


def aut2x_login(usuario: str, senha: str) -> dict:
    """Confere usuário e senha no Aut2x.

    Retorna {"ok": bool, "erro": str | None, "usuario": str | None, "permissoes": list, "status": int}.
      ok=True  -> login aprovado; "usuario" traz o nome normalizado (minúsculas) e
                  "permissoes", o que o administrador liberou para ele (pode ser vazia).
      ok=False -> "erro": credenciais_invalidas, muitas_tentativas,
                  chave_invalida (configuração da SUA aplicação) ou indisponivel.
    """
    base = os.environ.get("AUT2X_URL", "").rstrip("/")
    chave = os.environ.get("AUT2X_KEY", "")
    if not base or not chave:
        raise RuntimeError("Configure AUT2X_URL e AUT2X_KEY no servidor.")

    try:
        resp = requests.post(
            f"{base}/v1/login",
            json={"usuario": usuario, "senha": senha},
            headers={"X-Aut2x-Key": chave, "Accept": "application/json"},
            timeout=(5, 10),  # 5 s para conectar, 10 s para responder
        )
    except requests.RequestException as e:
        log.error("Aut2x inacessível: %s", e)
        return {"ok": False, "erro": "indisponivel", "usuario": None, "permissoes": [], "status": 0}

    try:
        dados = resp.json()
    except ValueError:
        log.error("Aut2x respondeu algo que não é JSON (HTTP %s).", resp.status_code)
        return {"ok": False, "erro": "indisponivel", "usuario": None, "permissoes": [], "status": resp.status_code}

    # Só aprove com as DUAS condições: HTTP 200 e "ok" verdadeiro.
    if resp.status_code == 200 and isinstance(dados, dict) and dados.get("ok") is True:
        return {"ok": True, "erro": None, "usuario": dados["usuario"], "permissoes": dados.get("permissoes") or [], "email": dados.get("email"), "status": 200}

    erro = dados.get("erro") if isinstance(dados, dict) and isinstance(dados.get("erro"), str) else "indisponivel"
    if resp.status_code >= 500:
        erro = "indisponivel"
    if erro in ("chave_invalida", "indisponivel"):
        log.error(
            "Aut2x: %s (HTTP %s). Confira AUT2X_URL, AUT2X_KEY e se a aplicação está ativa no painel.",
            erro,
            resp.status_code,
        )
    return {"ok": False, "erro": erro, "usuario": None, "permissoes": [], "status": resp.status_code}


def aut2x_mensagem(erro):
    """Mensagem para mostrar na tela de login, a partir do código de erro."""
    return {
        "credenciais_invalidas": "Usuário ou senha incorretos.",
        "muitas_tentativas": "Muitas tentativas seguidas. Aguarde 15 minutos e tente de novo.",
    }.get(erro, "Não foi possível entrar agora. Tente de novo em instantes.")
