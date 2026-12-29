"""Exemplo completo de login com o Aut2x em Python + Flask.

  pip install -r requirements.txt
  AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... SECRET_KEY=um-texto-longo flask --app app run
  e abra http://localhost:5000
"""

import os
import secrets
import time
from datetime import timedelta
from functools import wraps

from flask import Flask, abort, redirect, render_template_string, request, session, url_for

from aut2x import aut2x_login, aut2x_mensagem

app = Flask(__name__)
app.config.update(
    SECRET_KEY=os.environ.get("SECRET_KEY", "troque-isto"),  # assina o cookie de sessão
    SESSION_COOKIE_HTTPONLY=True,  # JavaScript da página não lê o cookie
    SESSION_COOKIE_SAMESITE="Lax",
    SESSION_COOKIE_SECURE=os.environ.get("FLASK_ENV_PRODUCAO") == "1",  # só HTTPS em produção
    PERMANENT_SESSION_LIFETIME=timedelta(hours=8),
)


def csrf_token():
    if "csrf" not in session:
        session["csrf"] = secrets.token_hex(16)
    return session["csrf"]


def conferir_csrf():
    if not secrets.compare_digest(session.get("csrf", ""), request.form.get("csrf", "")):
        abort(400, "A página expirou. Tente de novo.")


def exigir_login(f):
    @wraps(f)
    def interna(*args, **kwargs):
        if "usuario" not in session:
            return redirect(url_for("entrar"))
        return f(*args, **kwargs)

    return interna


def exigir_permissao(codigo):
    """Use depois de @exigir_login. A conferência é sempre no servidor."""

    def decorador(f):
        @wraps(f)
        def interna(*args, **kwargs):
            if codigo not in session.get("permissoes", []):
                abort(403, "Você não tem permissão para isto.")
            return f(*args, **kwargs)

        return interna

    return decorador


PAGINA = """<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>Minha aplicação</title></head><body>
{% if usuario %}
  <h1>Olá, {{ usuario }}!</h1>
  <p>Esta é uma página protegida.</p>
  <form method="post" action="{{ url_for('sair') }}">
    <input type="hidden" name="csrf" value="{{ csrf }}"><button>Sair</button>
  </form>
{% else %}
  <h1>Entrar</h1>
  {% if erro %}<p style="color:#b91c1c">{{ erro }}</p>{% endif %}
  <form method="post">
    <input type="hidden" name="csrf" value="{{ csrf }}">
    <p><label>Usuário<br><input name="usuario" autocomplete="username" required></label></p>
    <p><label>Senha<br><input name="senha" type="password" autocomplete="current-password" required></label></p>
    <button>Entrar</button>
  </form>
{% endif %}
</body></html>"""


@app.route("/")
@exigir_login
def inicio():
    return render_template_string(PAGINA, usuario=session["usuario"], csrf=csrf_token())


@app.route("/relatorios")
@exigir_login
@exigir_permissao("relatorios.ver")
def relatorios():
    return "Relatórios liberados."


@app.route("/entrar", methods=["GET", "POST"])
def entrar():
    erro = None
    if request.method == "POST":
        conferir_csrf()
        r = aut2x_login(request.form.get("usuario", "").strip(), request.form.get("senha", ""))
        if r["ok"]:
            session.clear()  # descarta a sessão anterior ao login
            session.permanent = True
            session["usuario"] = r["usuario"]  # nome normalizado devolvido pelo Aut2x
            session["permissoes"] = r["permissoes"]  # o que ele pode fazer, até o próximo login
            session["desde"] = int(time.time())
            return redirect(url_for("inicio"))
        erro = aut2x_mensagem(r["erro"])
    return render_template_string(PAGINA, usuario=None, erro=erro, csrf=csrf_token())


@app.route("/sair", methods=["POST"])
def sair():
    conferir_csrf()
    session.clear()  # o Aut2x não guarda sessão: basta apagar a local
    return redirect(url_for("entrar"))
