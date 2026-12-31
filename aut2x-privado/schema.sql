-- Aut2x · modelo do banco (MySQL 5.7+ / MariaDB 10.3+)
-- Importe este arquivo no phpMyAdmin, com o banco do Aut2x selecionado (aba "Importar").
-- Todas as datas são gravadas em UTC.

SET NAMES utf8mb4;

-- Aplicações clientes (Interpres, AssessPro...). Cada uma tem uma chave de API,
-- guardada só como hash SHA-256.
CREATE TABLE IF NOT EXISTS a2x_apps (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug            VARCHAR(60)  NOT NULL,
  nome            VARCHAR(100) NOT NULL,
  descricao       VARCHAR(255) NOT NULL DEFAULT '',
  cor             CHAR(7)      NOT NULL DEFAULT '#0f766e',
  chave_hash      CHAR(64)     NULL DEFAULT NULL,
  chave_fim       VARCHAR(8)   NOT NULL DEFAULT '',
  chave_criada_em DATETIME     NULL DEFAULT NULL,
  ativa           TINYINT(1)   NOT NULL DEFAULT 1,
  criada_em       DATETIME     NOT NULL,
  cadastro_aberto    TINYINT(1) NOT NULL DEFAULT 0, -- 1 = o próprio usuário pode pedir a conta
  cadastro_aprovacao TINYINT(1) NOT NULL DEFAULT 1, -- 1 = a conta espera a aprovação do administrador
  cadastro_confirma  TINYINT(1) NOT NULL DEFAULT 0, -- 1 = exige confirmar o e-mail (precisa do envio configurado)
  login_email        TINYINT(1) NOT NULL DEFAULT 0, -- 1 = o login aprovado devolve o e-mail do usuário
  PRIMARY KEY (id),
  UNIQUE KEY uk_slug (slug),
  KEY ix_chave_hash (chave_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuários finais, únicos por aplicação. Senha com password_hash (bcrypt).
CREATE TABLE IF NOT EXISTS a2x_usuarios (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id        BIGINT UNSIGNED NOT NULL,
  usuario       VARCHAR(60)  NOT NULL,
  senha_hash    VARCHAR(255) NOT NULL,
  ativo         TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em     DATETIME     NOT NULL,
  atualizado_em DATETIME     NOT NULL,
  ultimo_acesso DATETIME     NULL DEFAULT NULL,
  email           VARCHAR(190) NULL DEFAULT NULL,
  email_chave     VARCHAR(190) NULL DEFAULT NULL, -- e-mail sem apelidos (+algo), para valer uma conta por e-mail
  celular         VARCHAR(20)  NULL DEFAULT NULL, -- formato +5511999998888
  consentimento_em DATETIME    NULL DEFAULT NULL, -- aceite do aviso de privacidade (cadastro pelo próprio usuário)
  PRIMARY KEY (id),
  UNIQUE KEY uk_app_usuario (app_id, usuario),
  UNIQUE KEY uk_app_email (app_id, email_chave),
  CONSTRAINT fk_usuarios_app FOREIGN KEY (app_id) REFERENCES a2x_apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de permissões de cada aplicação (ex.: registros.ver). Definido no painel.
CREATE TABLE IF NOT EXISTS a2x_permissoes (
  id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id BIGINT UNSIGNED NOT NULL,
  codigo VARCHAR(60)  NOT NULL,
  nome   VARCHAR(100) NOT NULL DEFAULT '',
  ordem  INT          NOT NULL DEFAULT 0,
  inicial TINYINT(1)  NOT NULL DEFAULT 0, -- 1 = já vem marcada em quem se cadastra sozinho
  PRIMARY KEY (id),
  UNIQUE KEY uk_app_codigo (app_id, codigo),
  CONSTRAINT fk_permissoes_app FOREIGN KEY (app_id) REFERENCES a2x_apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O que cada usuário pode fazer. É esta lista que o login devolve em "permissoes".
CREATE TABLE IF NOT EXISTS a2x_usuario_permissoes (
  usuario_id   BIGINT UNSIGNED NOT NULL,
  permissao_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (usuario_id, permissao_id),
  KEY ix_permissao (permissao_id),
  CONSTRAINT fk_up_usuario FOREIGN KEY (usuario_id) REFERENCES a2x_usuarios (id) ON DELETE CASCADE,
  CONSTRAINT fk_up_permissao FOREIGN KEY (permissao_id) REFERENCES a2x_permissoes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedidos de conta feitos pelo próprio usuário. Viram a2x_usuarios só no fim do processo.
-- estado: email (falta confirmar o e-mail) | aprovacao (espera o administrador)
CREATE TABLE IF NOT EXISTS a2x_cadastros (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  app_id        BIGINT UNSIGNED NOT NULL,
  estado        VARCHAR(10)  NOT NULL DEFAULT 'email',
  usuario       VARCHAR(60)  NOT NULL,
  senha_hash    VARCHAR(255) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  email_chave   VARCHAR(190) NOT NULL,
  celular       VARCHAR(20)  NOT NULL,
  token_hash    CHAR(64)     NOT NULL,
  ip            VARCHAR(45)  NOT NULL DEFAULT '',
  criado_em     DATETIME     NOT NULL,
  confirmado_em DATETIME     NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_token (token_hash),
  KEY ix_app_estado (app_id, estado),
  CONSTRAINT fk_cadastros_app FOREIGN KEY (app_id) REFERENCES a2x_apps (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contagem para os limites do cadastro. Apagada depois de 2 dias.
-- tipo: tentativa | pedido | email | captcha (chave = desafio já usado)
CREATE TABLE IF NOT EXISTS a2x_cadastro_eventos (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  criado_em DATETIME        NOT NULL,
  tipo      VARCHAR(10)     NOT NULL,
  app_id    BIGINT UNSIGNED NULL DEFAULT NULL,
  ip        VARCHAR(45)     NOT NULL DEFAULT '',
  chave     CHAR(32)        NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_chave (chave),
  KEY ix_tipo_criado (tipo, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de cada tentativa de login (API, teste no painel, API de admin e login do painel).
-- origem: api | teste | admin | painel
CREATE TABLE IF NOT EXISTS a2x_logs (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  criado_em DATETIME        NOT NULL,
  app_id    BIGINT UNSIGNED NULL DEFAULT NULL,
  usuario   VARCHAR(60)     NOT NULL DEFAULT '',
  sucesso   TINYINT(1)      NOT NULL DEFAULT 0,
  motivo    VARCHAR(80)     NOT NULL DEFAULT '',
  ip        VARCHAR(45)     NOT NULL DEFAULT '',
  origem    VARCHAR(10)     NOT NULL DEFAULT 'api',
  PRIMARY KEY (id),
  KEY ix_criado_em (criado_em),
  KEY ix_app_criado (app_id, criado_em),
  KEY ix_app_usuario (app_id, usuario, criado_em),
  KEY ix_ip_criado (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Administradores do painel. O primeiro é criado pela tela de instalação do painel.
CREATE TABLE IF NOT EXISTS a2x_admins (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario       VARCHAR(60)  NOT NULL,
  senha_hash    VARCHAR(255) NOT NULL,
  criado_em     DATETIME     NOT NULL,
  ultimo_acesso DATETIME     NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações editáveis pelo painel (limite de tentativas, retenção de logs, hash da chave de admin...).
CREATE TABLE IF NOT EXISTS a2x_opcoes (
  nome  VARCHAR(60) NOT NULL,
  valor TEXT        NOT NULL,
  PRIMARY KEY (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO a2x_opcoes (nome, valor) VALUES
  ('versao_schema', '4'),
  ('limite_tentativas', '10'),
  ('retencao_dias', '180'),
  ('cabecalho_ip', ''),
  ('contato_privacidade', '');
