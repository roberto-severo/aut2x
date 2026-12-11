// Guarda e lê dados nas Chaves (Keychain) do macOS, com o framework Security.

import Foundation
import Security

enum Keychain {
    /// Troque pelo identificador do seu app (ex.: o bundle id).
    static let servico = "com.exemplo.aut2x"

    struct Erro: Error { let status: OSStatus }

    private static func busca(_ conta: String) -> [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: servico,
            kSecAttrAccount as String: conta,
        ]
    }

    static func salvar(_ dados: Data, conta: String) throws {
        SecItemDelete(busca(conta) as CFDictionary) // substitui se já existir
        var item = busca(conta)
        item[kSecValueData as String] = dados
        item[kSecAttrAccessible as String] = kSecAttrAccessibleWhenUnlocked
        let status = SecItemAdd(item as CFDictionary, nil)
        guard status == errSecSuccess else { throw Erro(status: status) }
    }

    static func ler(conta: String) -> Data? {
        var consulta = busca(conta)
        consulta[kSecReturnData as String] = true
        consulta[kSecMatchLimit as String] = kSecMatchLimitOne
        var resultado: AnyObject?
        guard SecItemCopyMatching(consulta as CFDictionary, &resultado) == errSecSuccess else { return nil }
        return resultado as? Data
    }

    static func apagar(conta: String) {
        SecItemDelete(busca(conta) as CFDictionary)
    }
}
