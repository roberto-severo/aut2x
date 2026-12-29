// Estado de login do app: configuração (no Keychain) e usuário logado (só em memória).

import Foundation
import os

@MainActor
final class Sessao: ObservableObject {
    @Published private(set) var config: Aut2xConfig?
    @Published private(set) var usuario: String?
    @Published private(set) var permissoes: [String] = [] // o que o usuário pode fazer
    @Published private(set) var entrando = false
    @Published var mensagem: String?

    private let log = Logger(subsystem: Keychain.servico, category: "login")
    private static let contaConfig = "configuracao"

    init() {
        if let dados = Keychain.ler(conta: Self.contaConfig) {
            config = try? JSONDecoder().decode(Aut2xConfig.self, from: dados)
        }
    }

    /// Primeiro uso: grava endereço e chave no Keychain. A chave não vai dentro do app.
    func configurar(endereco: String, chave: String) throws {
        let chave = chave.trimmingCharacters(in: .whitespacesAndNewlines)
        guard let url = URL(string: endereco.trimmingCharacters(in: .whitespacesAndNewlines)),
              url.scheme == "https", url.host != nil else {
            throw ErroDeConfiguracao(mensagem: "O endereço precisa começar com https://")
        }
        guard chave.range(of: "^a2x_[0-9a-f]{40}$", options: .regularExpression) != nil else {
            throw ErroDeConfiguracao(mensagem: "A chave deve ter o formato a2x_ seguido de 40 caracteres.")
        }
        let nova = Aut2xConfig(url: url, chave: chave)
        try Keychain.salvar(JSONEncoder().encode(nova), conta: Self.contaConfig)
        config = nova
    }

    func entrar(usuario: String, senha: String) async {
        guard let config, !entrando else { return }
        entrando = true
        defer { entrando = false }

        let nome = usuario.trimmingCharacters(in: .whitespacesAndNewlines)
        switch await Aut2xCliente(config: config).login(usuario: nome, senha: senha) {
        case .aprovado(let normalizado, let permissoes):
            self.usuario = normalizado
            self.permissoes = permissoes
            mensagem = nil
        case .recusado(let erro):
            mensagem = erro.mensagem
            if erro == .chaveInvalida || erro == .indisponivel {
                // Nunca registre a senha. O nome do erro basta para investigar.
                log.error("Aut2x recusou: \(erro.rawValue, privacy: .public)")
            }
        }
    }

    /// Ex.: `if sessao.pode("relatorios.ver") { ... }`
    func pode(_ codigo: String) -> Bool {
        permissoes.contains(codigo)
    }

    /// Sair: o Aut2x não guarda sessão, basta esquecer o usuário.
    func sair() {
        usuario = nil
        permissoes = []
    }

    /// Para trocar de chave ou de endereço.
    func apagarConfiguracao() {
        Keychain.apagar(conta: Self.contaConfig)
        config = nil
        usuario = nil
        permissoes = []
    }
}

struct ErroDeConfiguracao: LocalizedError {
    let mensagem: String
    var errorDescription: String? { mensagem }
}
