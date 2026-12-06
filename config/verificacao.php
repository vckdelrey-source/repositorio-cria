<?php
declare(strict_types=1);

function resolverPerfilPorDominio(string $email): ?string
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    if (str_ends_with($email, '@aluno.educacao.pe.gov.br')) {
        return 'educando';
    }

    if (str_ends_with($email, '@adm.educacao.pe.gov.br')) {
        return 'gestao';
    }

    return null;
}

function gerarCodigoPorPerfil(string $perfil): string
{
    if ($perfil === 'gestao') {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alfabeto) - 1;
        $bloco = '';
        for ($i = 0; $i < 6; $i++) {
            $bloco .= $alfabeto[random_int(0, $max)];
        }
        return 'GEST-' . $bloco;
    }

    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function enviarEmailVerificacao(
    string $emailDestino,
    string $nomeDestino,
    string $perfil,
    string $codigo,
    string $instituicaoNome,
    string $siglaInstituicao
): bool {
    $nomeSeguro = htmlspecialchars($nomeDestino, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $instSegura = htmlspecialchars($instituicaoNome, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siglaSegura = htmlspecialchars($siglaInstituicao, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $codigoSeguro = htmlspecialchars($codigo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if ($perfil === 'gestao') {
        $assunto = 'Convite formal e código de acesso — Empodera CRIA (' . $siglaInstituicao . ')';
        $mensagemCurta = "Sua presença na gestão fortalece o acolhimento, a inovação e a autonomia das estudantes na {$instituicaoNome} ({$siglaInstituicao}).";
        $mensagemCurtaSegura = htmlspecialchars($mensagemCurta, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $textoPlano = "Convite formal — Empodera CRIA\n\n"
            . "Prezado(a) {$nomeDestino},\n\n"
            . "{$mensagemCurta}\n\n"
            . "Confirmamos o seu convite para atuar no espaço Empodera CRIA da {$instituicaoNome} ({$siglaInstituicao}) com o perfil de Gestão. "
            . "Por segurança, seu acesso nasce bloqueado até a confirmação deste convite.\n\n"
            . "Seu código de ativação (válido por 15 minutos): {$codigo}\n\n"
            . "Atenciosamente,\nEquipe Empodera CRIA";

        $corpoHtml = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#170428;font-family:Arial,sans-serif;color:#fdf4ff;">
  <div style="max-width:560px;margin:0 auto;background:#2b0747;border:1px solid #f5bfe0;border-radius:14px;padding:28px;">
    <p style="margin:0 0 8px;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#f9a8d4;">Convite Institucional • Perfil Gestão</p>
    <h2 style="margin:0 0 16px;color:#ffffff;font-size:22px;">Empodera CRIA</h2>
    <p style="margin:0 0 12px;line-height:1.6;color:#fce7f3;">Prezado(a) <strong>{$nomeSeguro}</strong>,</p>
    <p style="margin:0 0 14px;line-height:1.6;color:#ffffff;font-style:italic;">
      "{$mensagemCurtaSegura}"
    </p>
    <p style="margin:0 0 14px;line-height:1.6;color:#fce7f3;">
      Formalizamos o seu convite para integrar o espaço <strong>Empodera CRIA</strong> na <strong>{$instSegura}</strong> (<strong>{$siglaSegura}</strong>).
    </p>
    <p style="margin:0 0 18px;line-height:1.6;color:#fce7f3;">
      Sua conta foi criada inicialmente bloqueada e será liberada assim que você confirmar o código de convite abaixo na tela de verificação (válido por 15 minutos):
    </p>
    <div style="text-align:center;margin:20px 0;padding:16px;background:#170428;border:1.5px dashed #f9a8d4;border-radius:10px;">
      <span style="font-family:monospace;font-size:24px;font-weight:700;letter-spacing:3px;color:#ffffff;">{$codigoSeguro}</span>
    </div>
    <p style="margin:18px 0 0;font-size:13px;line-height:1.5;color:#f5bfe0;">
      Caso você não tenha solicitado este acesso, desconsidere esta mensagem.
    </p>
  </div>
</body>
</html>
HTML;
    } else {
        $assunto = 'Código de verificação de e-mail — Empodera CRIA';
        $mensagemCurta = "Que bom ter você aqui! O Empodera CRIA é um espaço feito para somar com a sua jornada na {$instituicaoNome} ({$siglaInstituicao}).";
        $mensagemCurtaSegura = htmlspecialchars($mensagemCurta, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $textoPlano = "Empodera CRIA — Verificação de e-mail\n\n"
            . "Olá, {$nomeDestino}!\n\n"
            . "{$mensagemCurta}\n\n"
            . "Seu cadastro na {$instituicaoNome} ({$siglaInstituicao}) foi iniciado e está bloqueado até a confirmação do e-mail. "
            . "Digite este código de 6 dígitos na tela de verificação (válido por 15 minutos):\n\n"
            . "Código: {$codigo}\n\n"
            . "Se você não fez este cadastro, ignore este e-mail.";

        $corpoHtml = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<body style="margin:0;padding:24px;background:#170428;font-family:Arial,sans-serif;color:#fdf4ff;">
  <div style="max-width:520px;margin:0 auto;background:#2b0747;border:1px solid #f5bfe0;border-radius:14px;padding:26px;">
    <h2 style="margin:0 0 12px;color:#ffffff;">Empodera CRIA</h2>
    <p style="margin:0 0 10px;line-height:1.6;color:#fce7f3;">
      Olá, <strong>{$nomeSeguro}</strong>!
    </p>
    <p style="margin:0 0 14px;line-height:1.6;color:#ffffff;font-style:italic;">
      "{$mensagemCurtaSegura}"
    </p>
    <p style="margin:0 0 16px;line-height:1.6;color:#fce7f3;">
      Seu cadastro na <strong>{$instSegura}</strong> ({$siglaSegura}) está bloqueado até a confirmação do e-mail. Digite este código de 6 dígitos na tela de verificação (válido por 15 minutos):
    </p>
    <div style="text-align:center;margin:18px 0;padding:14px;background:#170428;border:1px solid #f9a8d4;border-radius:10px;">
      <span style="font-family:monospace;font-size:26px;font-weight:700;letter-spacing:5px;color:#ffffff;">{$codigoSeguro}</span>
    </div>
  </div>
</body>
</html>
HTML;
    }

    $logDir = __DIR__ . '/../storage';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $logEntry = sprintf(
        "[%s] PARA: %s | PERFIL: %s | CODIGO: %s | ASSUNTO: %s | MSG: %s\n",
        date('Y-m-d H:i:s'),
        $emailDestino,
        $perfil,
        $codigo,
        $assunto,
        $mensagemCurta
    );
    @file_put_contents($logDir . '/emails_debug.log', $logEntry, FILE_APPEND);

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: Empodera CRIA <noreply@educacao.pe.gov.br>',
    ];

    $enviado = @mail($emailDestino, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpoHtml, implode("\r\n", $headers));
    if (!$enviado) {
        error_log("Empodera CRIA: mail() não enviou diretamente para {$emailDestino}; registrado em storage/emails_debug.log");
    }

    return true;
}
