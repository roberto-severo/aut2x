// Cliente do Aut2x: só Foundation (URLSession com async/await).
// Copie este arquivo para o seu projeto sem mudanças.

import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking // só no Linux; no macOS não é necessário
#endif

/// Endereço da instalação do Aut2x e chave de API da aplicação.
struct Aut2xConfig: Codable, Equatable {
    var url: URL       // ex.: https://seu-dominio.com/aut2x
    var chave: String  // a2x_ + 40 caracteres hexadecimais
}

/// Motivos de recusa. Os três primeiros são os códigos "erro" da API.
enum Aut2xErro: String, Error {
    case credenciaisInvalidas = "credenciais_invalidas"
    case muitasTentativas = "muitas_tentativas"
    case chaveInvalida = "chave_invalida" // problema de configuração do app
    case indisponivel                     // rede, tempo esgotado, Aut2x fora do ar

    /// Mensagem para mostrar na tela de login.
    var mensagem: String {
        switch self {
        case .credenciaisInvalidas: return "Usuário ou senha incorretos."
        case .muitasTentativas: return "Muitas tentativas seguidas. Aguarde 15 minutos e tente de novo."
        case .chaveInvalida, .indisponivel: return "Não foi possível entrar agora. Tente de novo em instantes."
        }
    }
}

enum Aut2xResultado: Equatable {
    case aprovado(usuario: String, permissoes: [String]) // nome em minúsculas e o que ele pode fazer
    case recusado(Aut2xErro)
}

struct Aut2xCliente {
    let config: Aut2xConfig
    var sessao: URLSession = .shared

    /// Confere usuário e senha no Aut2x (POST /v1/login).
    /// Só aprova com HTTP 200 e "ok": true. Qualquer outra coisa é recusa.
    func login(usuario: String, senha: String) async -> Aut2xResultado {
        var pedido = URLRequest(url: config.url.appendingPathComponent("v1/login"))
        pedido.httpMethod = "POST"
        pedido.timeoutInterval = 10
        pedido.setValue("application/json", forHTTPHeaderField: "Content-Type")
        pedido.setValue("application/json", forHTTPHeaderField: "Accept")
        pedido.setValue(config.chave, forHTTPHeaderField: "X-Aut2x-Key")
        pedido.httpBody = try? JSONEncoder().encode(["usuario": usuario, "senha": senha])

        let dados: Data
        let resposta: URLResponse
        do {
            (dados, resposta) = try await sessao.data(for: pedido)
        } catch {
            return .recusado(.indisponivel)
        }
        guard let http = resposta as? HTTPURLResponse else { return .recusado(.indisponivel) }

        struct Corpo: Decodable {
            let ok: Bool?
            let usuario: String?
            let permissoes: [String]?
            let erro: String?
        }
        guard let corpo = try? JSONDecoder().decode(Corpo.self, from: dados) else {
            return .recusado(.indisponivel)
        }
        if http.statusCode == 200, corpo.ok == true, let nome = corpo.usuario {
            return .aprovado(usuario: nome, permissoes: corpo.permissoes ?? [])
        }
        if http.statusCode >= 500 { return .recusado(.indisponivel) }
        return .recusado(Aut2xErro(rawValue: corpo.erro ?? "") ?? .indisponivel)
    }
}
