
CREATE TABLE instituicoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(160) NOT NULL,
    sigla VARCHAR(30) NOT NULL,
    dominio_email VARCHAR(120) NOT NULL,
    ativa TINYINT(1) DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instituicao_id INT NOT NULL,
    nome VARCHAR(120) NOT NULL,
    email_institucional VARCHAR(160) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('educando', 'gestao', 'admin_db') NOT NULL DEFAULT 'educando',
    ativo TINYINT(1) DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_instituicao FOREIGN KEY (instituicao_id) REFERENCES instituicoes(id)
);

CREATE TABLE absorventes_avisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instituicao_id INT NOT NULL,
    titulo VARCHAR(140) NOT NULL,
    data_distribuicao DATE NOT NULL,
    horario VARCHAR(80) NOT NULL,
    local_retirada VARCHAR(140) NOT NULL,
    orientacoes TEXT,
    disponivel TINYINT(1) DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_absorventes_avisos_inst FOREIGN KEY (instituicao_id) REFERENCES instituicoes(id)
);

CREATE TABLE absorventes_estoque (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instituicao_id INT NOT NULL,
    tipo ENUM('entrada', 'saida') NOT NULL,
    quantidade INT NOT NULL CHECK (quantidade > 0),
    observacao VARCHAR(255),
    registrado_por INT NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_absorventes_estoque_inst FOREIGN KEY (instituicao_id) REFERENCES instituicoes(id),
    CONSTRAINT fk_absorventes_estoque_user FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
);

CREATE TABLE psico_horarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instituicao_id INT NOT NULL,
    data_atendimento DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fim TIME NOT NULL,
    status ENUM('livre', 'ocupado', 'bloqueado') NOT NULL DEFAULT 'livre',
    CONSTRAINT fk_psico_horarios_inst FOREIGN KEY (instituicao_id) REFERENCES instituicoes(id)
);

CREATE TABLE psico_agendamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    horario_id INT NOT NULL,
    usuario_id INT NOT NULL,
    status ENUM('agendado', 'cancelado', 'remarcado') NOT NULL DEFAULT 'agendado',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_psico_ag_horario FOREIGN KEY (horario_id) REFERENCES psico_horarios(id),
    CONSTRAINT fk_psico_ag_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE market_produtos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    instituicao_id INT NOT NULL,
    vendedor_id INT NOT NULL,
    titulo VARCHAR(140) NOT NULL,
    descricao TEXT NOT NULL,
    categoria ENUM('livros', 'materiais_tecnicos', 'eletronicos', 'vestuario', 'outros') NOT NULL DEFAULT 'outros',
    estado_conservacao ENUM('novo', 'otimo', 'bom', 'uso_moderado') NOT NULL DEFAULT 'bom',
    tipo_negociacao ENUM('venda', 'troca', 'doacao') NOT NULL DEFAULT 'troca',
    valor DECIMAL(10,2) DEFAULT 0.00,
    imagem VARCHAR(255) DEFAULT NULL,
    status ENUM('disponivel', 'negociando', 'concluido') NOT NULL DEFAULT 'disponivel',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_market_prod_inst FOREIGN KEY (instituicao_id) REFERENCES instituicoes(id),
    CONSTRAINT fk_market_prod_vendedor FOREIGN KEY (vendedor_id) REFERENCES usuarios(id)
);

INSERT INTO instituicoes (nome, sigla, dominio_email) VALUES
('ETE Maria Eduarda Ramos de Barros', 'ETEMERB', 'edu.pe.gov.br');

-- Senha de teste para ambas as contas: password
INSERT INTO usuarios (instituicao_id, nome, email_institucional, senha_hash, perfil) VALUES
(1, 'Estudante Teste', 'estudante@etemerb.edu.pe.gov.br', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'educando'),
(1, 'Equipe de Gestão', 'gestao@etemerb.edu.pe.gov.br', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'gestao');

INSERT INTO absorventes_avisos (instituicao_id, titulo, data_distribuicao, horario, local_retirada, orientacoes, disponivel) VALUES
(1, 'Retirada Semanal — Cuidados e Dignidade', CURDATE(), '13:30 às 14:30', 'Sala de Assistência / Enfermaria', 'Atendimento discreto e acolhedor. Não é necessário justificativa.', 1);

INSERT INTO absorventes_estoque (instituicao_id, tipo, quantidade, observacao, registrado_por) VALUES
(1, 'entrada', 120, 'Lote inicial recebido', 2);

INSERT INTO psico_horarios (instituicao_id, data_atendimento, hora_inicio, hora_fim, status) VALUES
(1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '09:00:00', '09:45:00', 'livre'),
(1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', '10:45:00', 'livre'),
(1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:00:00', '14:45:00', 'livre');

INSERT INTO market_produtos (instituicao_id, vendedor_id, titulo, descricao, categoria, estado_conservacao, tipo_negociacao, valor, status) VALUES
(1, 1, 'Livro de Lógica e Algoritmos', 'Exemplar bem conservado, sem rasuras, ideal para iniciantes.', 'livros', 'otimo', 'troca', 0.00, 'disponivel'),
(1, 1, 'Kit Protoboard e Jumpers', 'Usado apenas em aulas práticas, funcionando perfeitamente.', 'materiais_tecnicos', 'bom', 'venda', 25.00, 'disponivel');

-- Tabela de status da porta da Psicologia Escolar (Sensor IoT)
CREATE TABLE IF NOT EXISTS status_sala_psicologia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sala VARCHAR(80) NOT NULL DEFAULT 'Sala da Psicologia Escolar',
    status_porta ENUM('livre', 'ocupado') NOT NULL DEFAULT 'livre',
    origem VARCHAR(50) NOT NULL DEFAULT 'sensor_porta',
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO status_sala_psicologia (id, sala, status_porta, origem)
VALUES (1, 'Sala da Psicologia Escolar', 'livre', 'sistema_inicial')
ON DUPLICATE KEY UPDATE sala = sala;

-- Tabela de status da porta da Psicologia Escolar (Sensor IoT)
CREATE TABLE IF NOT EXISTS status_sala_psicologia (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sala VARCHAR(80) NOT NULL DEFAULT 'Sala da Psicologia Escolar',
    status_porta ENUM('livre', 'ocupado') NOT NULL DEFAULT 'livre',
    origem VARCHAR(50) NOT NULL DEFAULT 'sensor_porta',
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO status_sala_psicologia (id, sala, status_porta, origem)
VALUES (1, 'Sala da Psicologia Escolar', 'livre', 'sistema_inicial')
ON DUPLICATE KEY UPDATE sala = sala;
