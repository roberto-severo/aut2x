// Ponto de entrada do app de exemplo.

import AppKit
import SwiftUI

@main
struct Aut2xExemploApp: App {
    @StateObject private var sessao = Sessao()

    init() {
        // Necessário só porque o exemplo roda com "swift run", fora de um pacote .app.
        NSApplication.shared.setActivationPolicy(.regular)
        NSApplication.shared.activate(ignoringOtherApps: true)
    }

    var body: some Scene {
        WindowGroup("Aut2x · exemplo") {
            RaizView().environmentObject(sessao)
        }
    }
}
