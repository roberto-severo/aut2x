// Telas em SwiftUI: configuração (primeiro uso), login e página protegida.

import SwiftUI

struct RaizView: View {
    @EnvironmentObject private var sessao: Sessao

    var body: some View {
        Group {
            if sessao.config == nil {
                ConfiguracaoView()
            } else if let usuario = sessao.usuario {
                InicioView(usuario: usuario)
            } else {
                LoginView()
            }
        }
        .padding(24)
        .frame(minWidth: 420, minHeight: 260)
    }
}

struct ConfiguracaoView: View {
    @EnvironmentObject private var sessao: Sessao
    @State private var endereco = "https://"
    @State private var chave = ""
    @State private var erro: String?

    var body: some View {
        Form {
            Text("Configurar o Aut2x").font(.title2)
            TextField("Endereço do Aut2x", text: $endereco)
            SecureField("Chave da aplicação (a2x_...)", text: $chave)
            if let erro { Text(erro).foregroundStyle(.red) }
            Button("Salvar no Keychain") {
                do {
                    try sessao.configurar(endereco: endereco, chave: chave)
                    chave = ""
                } catch {
                    self.erro = error.localizedDescription
                }
            }
            .keyboardShortcut(.defaultAction)
        }
    }
}

struct LoginView: View {
    @EnvironmentObject private var sessao: Sessao
    @State private var usuario = ""
    @State private var senha = ""

    var body: some View {
        Form {
            Text("Entrar").font(.title2)
            TextField("Usuário", text: $usuario)
            SecureField("Senha", text: $senha)
            if let mensagem = sessao.mensagem { Text(mensagem).foregroundStyle(.red) }
            HStack {
                Button("Entrar") {
                    let s = senha
                    senha = "" // não deixa a senha na tela depois de enviar
                    Task { await sessao.entrar(usuario: usuario, senha: s) }
                }
                .keyboardShortcut(.defaultAction)
                .disabled(usuario.isEmpty || senha.isEmpty || sessao.entrando)
                if sessao.entrando { ProgressView().controlSize(.small) }
            }
            Button("Trocar endereço ou chave") { sessao.apagarConfiguracao() }
                .buttonStyle(.link)
        }
    }
}

struct InicioView: View {
    @EnvironmentObject private var sessao: Sessao
    let usuario: String

    var body: some View {
        VStack(spacing: 16) {
            Text("Olá, \(usuario)!").font(.title)
            Text("Esta é a parte protegida do app.")
            Button("Sair") { sessao.sair() }
        }
    }
}
