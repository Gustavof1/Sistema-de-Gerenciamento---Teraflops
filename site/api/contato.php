<?php
/**
 * TeraFlops — recebe o formulário de contato da landing page.
 *
 * Arquivo único, sem framework: é o caminho mais barato para uma
 * página estática. Grava em SQLite e dispara um aviso por e-mail.
 *
 * Configure o destino em /var/www/teraflops/config/contato.php:
 *
 *   <?php return [
 *       'to'    => 'contato@teraflops.com.br',
 *       'from'  => 'site@teraflops.com.br',
 *       'db'    => '/var/www/teraflops/data/leads.sqlite',
 *   ];
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'Método não permitido']);
    exit;
}

$config = [
    'to'   => 'contato@teraflops.com.br',
    'from' => 'site@teraflops.com.br',
    'db'   => __DIR__ . '/../../data/leads.sqlite',
];
$configFile = __DIR__ . '/../../config/contato.php';
if (is_file($configFile)) {
    $config = array_merge($config, require $configFile);
}

// ---------------------------------------------------------------------
//  Anti-spam: campo escondido que só robô preenche.
//  Responde 200 de propósito — o bot acha que funcionou e não insiste.
// ---------------------------------------------------------------------
if (! empty($_POST['website'])) {
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------------
//  Validação
// ---------------------------------------------------------------------
$limpar = static fn (?string $v, int $max = 500): string
    => mb_substr(trim(strip_tags((string) $v)), 0, $max);

$nome     = $limpar($_POST['nome']     ?? '', 120);
$telefone = $limpar($_POST['telefone'] ?? '', 30);
$servico  = $limpar($_POST['servico']  ?? '', 60);
$mensagem = $limpar($_POST['mensagem'] ?? '', 2000);

$erros = [];
if (mb_strlen($nome) < 2) {
    $erros[] = 'Informe o seu nome.';
}
if (preg_match_all('/\d/', $telefone) < 10) {
    $erros[] = 'Informe um telefone com DDD.';
}
// Link no corpo da mensagem é quase sempre spam num formulário destes.
if (preg_match('#https?://#i', $mensagem)) {
    $erros[] = 'Não inclua links na mensagem.';
}

if ($erros) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'erros' => $erros], JSON_UNESCAPED_UNICODE);
    exit;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

// ---------------------------------------------------------------------
//  Grava
// ---------------------------------------------------------------------
try {
    $dir = dirname($config['db']);
    if (! is_dir($dir)) {
        mkdir($dir, 0750, true);
    }

    $pdo = new PDO('sqlite:' . $config['db'], null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS leads (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            nome       TEXT NOT NULL,
            telefone   TEXT NOT NULL,
            servico    TEXT,
            mensagem   TEXT,
            ip         TEXT,
            created_at TEXT NOT NULL
        )
    ');

    // Limite simples por IP: 3 envios por hora.
    $recentes = $pdo->prepare(
        "SELECT COUNT(*) FROM leads WHERE ip = ? AND created_at > datetime('now','-1 hour')"
    );
    $recentes->execute([$ip]);
    if ((int) $recentes->fetchColumn() >= 3) {
        http_response_code(429);
        echo json_encode([
            'ok'   => false,
            'erro' => 'Você já enviou várias mensagens. Chame no WhatsApp que respondemos na hora.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $pdo->prepare('
        INSERT INTO leads (nome, telefone, servico, mensagem, ip, created_at)
        VALUES (?, ?, ?, ?, ?, datetime("now"))
    ');
    $stmt->execute([$nome, $telefone, $servico, $mensagem, $ip]);
} catch (Throwable $e) {
    error_log('[teraflops/contato] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'   => false,
        'erro' => 'Não conseguimos registrar agora. Chame no WhatsApp.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------------
//  Avisa a equipe. Falha aqui não invalida o lead — ele já está salvo.
// ---------------------------------------------------------------------
$corpo = <<<TXT
Novo contato pelo site

Nome ....: {$nome}
WhatsApp : {$telefone}
Serviço .: {$servico}

Mensagem:
{$mensagem}

--
Recebido em: {$_SERVER['HTTP_HOST']} em
TXT;
$corpo .= ' ' . date('d/m/Y H:i') . "\nIP: {$ip}\n";

@mail(
    $config['to'],
    "[Site] {$servico} — {$nome}",
    $corpo,
    implode("\r\n", [
        'From: TeraFlops Site <' . $config['from'] . '>',
        'Reply-To: ' . $config['from'],
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: teraflops-site',
    ])
);

echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
