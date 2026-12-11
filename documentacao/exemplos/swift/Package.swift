// swift-tools-version:5.9
// Exemplo mínimo de login com o Aut2x em Swift + SwiftUI, para macOS.
// Rodar:  cd documentacao/exemplos/swift && swift run
import PackageDescription

let package = Package(
    name: "Aut2xExemplo",
    platforms: [.macOS(.v13)],
    targets: [
        .executableTarget(name: "Aut2xExemplo", path: "Sources/Aut2xExemplo")
    ]
)
