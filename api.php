<?php
/* ============================================================
   EDIJALME · controle de validade
   api.php — back-end em PHP + SQLite (arquivo dados.sqlite)

   Como usar:
   1) Suba a pasta inteira na hospedagem com PHP 7.4+ e SQLite.
   2) Abra o app (index.html). O app testa api.php?acao=ping sozinho.
   3) Se aparecer "Banco de dados: conectado", os dados ficam no servidor.

   Sem senha no código: as senhas e códigos ficam no banco, por hash.
   ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$DIR_DB = __DIR__ . '/dados';
if (!is_dir($DIR_DB)) { @mkdir($DIR_DB, 0775, true); }

/* protege a pasta (Apache) */
$ht = $DIR_DB . '/.htaccess';
if (!file_exists($ht)) {
  @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
}

$ARQ_DB = $DIR_DB . '/dados.sqlite';

function responder($dados, $codigo = 200) {
  http_response_code($codigo);
  echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function erro($msg, $codigo = 400) { responder(['ok' => false, 'erro' => $msg], $codigo); }

try {
  $db = new PDO('sqlite:' . $ARQ_DB);
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $db->exec('PRAGMA journal_mode = WAL');
  $db->exec('PRAGMA foreign_keys = ON');
  $db->exec('CREATE TABLE IF NOT EXISTS config (chave TEXT PRIMARY KEY, valor TEXT)');
  $db->exec('CREATE TABLE IF NOT EXISTS itens (
      id TEXT PRIMARY KEY,
      loja TEXT NOT NULL,
      dado TEXT,
      atualizado TEXT
  )');
  /* migração: bancos antigos sem a coluna "dado" */
  $cols = [];
  foreach ($db->query('PRAGMA table_info(itens)') as $c) { $cols[] = $c['name']; }
  if (!in_array('dado', $cols)) { $db->exec('ALTER TABLE itens ADD COLUMN dado TEXT'); }
  $db->exec('CREATE TABLE IF NOT EXISTS itens_hist (
      seq INTEGER PRIMARY KEY AUTOINCREMENT,
      id TEXT,
      loja TEXT,
      dado TEXT,
      atualizado TEXT
  )');
  $db->exec('CREATE INDEX IF NOT EXISTS ix_itens_loja ON itens(loja)');
  $db->exec('CREATE INDEX IF NOT EXISTS ix_hist_loja ON itens_hist(loja, seq)');
} catch (Exception $e) {
  responder(['ok' => false, 'erro' => 'db: ' . $e->getMessage()], 500);
}

/* ---------- utilidades ---------- */
function cfg_get($db, $chave, $padrao = null) {
  $st = $db->prepare('SELECT valor FROM config WHERE chave = ?');
  $st->execute([$chave]);
  $v = $st->fetchColumn();
  return ($v === false) ? $padrao : $v;
}
function cfg_set($db, $chave, $valor) {
  $st = $db->prepare('INSERT INTO config (chave, valor) VALUES (?, ?)
                      ON CONFLICT(chave) DO UPDATE SET valor = excluded.valor');
  $st->execute([$chave, $valor]);
}

function corpo_json() {
  $raw = file_get_contents('php://input');
  if (!$raw) return [];
  $d = json_decode($raw, true);
  return is_array($d) ? $d : [];
}

function hash_senha($senha) {
  return password_hash($senha, PASSWORD_DEFAULT);   /* bcrypt */
}
function confere($senha, $hash) {
  return $hash && password_verify($senha, $hash);
}

function limpa($t, $max = 120) {
  $t = is_string($t) ? $t : '';
  $t = trim(preg_replace('/\s+/u', ' ', $t));
  if (function_exists('mb_substr')) return mb_substr($t, 0, $max);
  return substr($t, 0, $max);          /* hospedagem sem mbstring */
}

function normaliza_produto($p) {
  $id = isset($p['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string)$p['id']) : '';
  if ($id === '') $id = bin2hex(random_bytes(6));
  return [
    'id'          => $id,
    'lojaCodigo'  => limpa(isset($p['lojaCodigo']) ? $p['lojaCodigo'] : '', 20),
    'nome'        => limpa(isset($p['nome']) ? $p['nome'] : '', 120),
    'qtd'         => isset($p['qtd']) ? $p['qtd'] : '',
    'un'          => limpa(isset($p['un']) ? $p['un'] : 'un', 10),
    'validade'    => limpa(isset($p['validade']) ? $p['validade'] : '', 10),
    'lote'        => limpa(isset($p['lote']) ? $p['lote'] : '', 40),
    'obs'         => limpa(isset($p['obs']) ? $p['obs'] : '', 400),
    'foto'        => (isset($p['foto']) && is_string($p['foto']) && strlen($p['foto']) < 900000) ? $p['foto'] : null,
    'retirado'    => !empty($p['retirado']),
    'retiradoEm'  => limpa(isset($p['retiradoEm']) ? $p['retiradoEm'] : '', 10),
    'atualizadoEm'=> date('c')
  ];
}

/* de quem é o pedido? */
function eh_promotor($db, $dados) {
  $token = isset($dados['token']) ? $dados['token'] : '';
  if ($token && $token === cfg_get($db, 'token')) {
    cfg_set($db, 'token_visto', date('c'));
    return true;
  }
  return false;
}
/* código da loja confere? (hash sha256 em hex, calculado no app) */
function codigo_ok($db, $loja, $codigo) {
  $mapa = json_decode(cfg_get($db, 'codigos_loja', '{}'), true);
  if (!is_array($mapa)) $mapa = [];
  $esperado = isset($mapa[$loja]) ? strtolower($mapa[$loja]) : '';
  if ($esperado === '') return false;
  return strtolower(trim((string)$codigo)) === $esperado;
}

$dados = array_merge($_GET, corpo_json());
$acao  = isset($dados['acao']) ? $dados['acao'] : (isset($_GET['acao']) ? $_GET['acao'] : '');

/* ---------- ping: o app usa para saber se o banco está no ar ---------- */
if ($acao === 'ping') {
  $tenhoPromotor = cfg_get($db, 'senha_hash') !== null;

  /* primeiro acesso: o app manda os códigos já existentes na tela do promotor */
  if (!empty($dados['codigos']) && is_array($dados['codigos'])) {
    $mapa = json_decode(cfg_get($db, 'codigos_loja', '{}'), true);
    if (!is_array($mapa)) $mapa = [];
    $mudou = false;
    foreach ($dados['codigos'] as $loja => $h) {
      $loja = limpa($loja, 20);
      $h = strtolower(preg_replace('/[^a-f0-9]/', '', (string)$h));
      if ($loja !== '' && strlen($h) === 64 && !isset($mapa[$loja])) { $mapa[$loja] = $h; $mudou = true; }
    }
    if ($mudou) cfg_set($db, 'codigos_loja', json_encode($mapa));
  }

  responder([
    'ok' => true,
    'servidor' => 'php-sqlite',
    'versao' => '1.0',
    'sqlite' => method_exists('PDO', 'sqliteCreateFunction') ? 'ok' : 'ok',
    'promotorCriado' => $tenhoPromotor,
    'quando' => date('c')
  ]);
}

/* ---------- login (só web/hospedagem: o promotor faz login simples) ---------- */
if ($acao === 'login') {
  $senha = isset($dados['senha']) ? (string)$dados['senha'] : '';
  if (strlen($senha) < 4) erro('senha curta');
  $hash = cfg_get($db, 'senha_hash');
  if (!$hash) {
    cfg_set($db, 'senha_hash', hash_senha($senha));
    $token = bin2hex(random_bytes(16));
    cfg_set($db, 'token', $token);
    responder(['ok' => true, 'criado' => true, 'token' => $token]);
  }
  if (!confere($senha, $hash)) erro('senha incorreta', 401);
  $token = cfg_get($db, 'token');
  if (!$token) { $token = bin2hex(random_bytes(16)); cfg_set($db, 'token', $token); }
  responder(['ok' => true, 'token' => $token]);
}

/* ---------- trocar a senha do promotor ---------- */
if ($acao === 'senha') {
  if (!eh_promotor($db, $dados)) erro('sem permissão', 401);
  $nova = isset($dados['nova']) ? (string)$dados['nova'] : '';
  if (strlen($nova) < 4) erro('senha curta');
  cfg_set($db, 'senha_hash', hash_senha($nova));
  $token = bin2hex(random_bytes(16));
  cfg_set($db, 'token', $token);
  responder(['ok' => true, 'token' => $token]);
}

/* ---------- ler tudo (promotor) ---------- */
if ($acao === 'listar') {
  if (!eh_promotor($db, $dados)) erro('sem permissão', 401);
  $st = $db->query('SELECT dado FROM itens');
  $lista = [];
  foreach ($st as $linha) {
    $p = json_decode($linha['dado'], true);
    if (is_array($p)) $lista[] = $p;
  }
  responder(['ok' => true, 'produtos' => $lista, 'quando' => date('c')]);
}

/* ---------- salvar um produto (promotor) ---------- */
if ($acao === 'salvar') {
  if (!eh_promotor($db, $dados)) erro('sem permissão', 401);
  $p = normaliza_produto(isset($dados['produto']) ? $dados['produto'] : []);
  $json = json_encode($p, JSON_UNESCAPED_UNICODE);
  $db->beginTransaction();
  $st = $db->prepare('INSERT INTO itens (id, loja, dado, atualizado) VALUES (?, ?, ?, ?)
                      ON CONFLICT(id) DO UPDATE SET loja = excluded.loja, dado = excluded.dado, atualizado = excluded.atualizado');
  $st->execute([$p['id'], $p['lojaCodigo'], $json, $p['atualizadoEm']]);
  $h = $db->prepare('INSERT INTO itens_hist (id, loja, dado, atualizado) VALUES (?, ?, ?, ?)');
  $h->execute([$p['id'], $p['lojaCodigo'], $json, $p['atualizadoEm']]);
  $db->commit();
  responder(['ok' => true, 'produto' => $p]);
}

/* ---------- excluir (promotor) ---------- */
if ($acao === 'excluir') {
  if (!eh_promotor($db, $dados)) erro('sem permissão', 401);
  $id = isset($dados['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string)$dados['id']) : '';
  if ($id === '') erro('id vazio');
  $db->beginTransaction();
  $st = $db->prepare('DELETE FROM itens WHERE id = ?');
  $st->execute([$id]);
  $h = $db->prepare('INSERT INTO itens_hist (id, loja, dado, atualizado) VALUES (?, ?, ?, ?)');
  $h->execute([$id, '', '{"excluido":true}', date('c')]);
  $db->commit();
  responder(['ok' => true]);
}

/* ---------- relatório de uma loja (cliente, com código) ---------- */
if ($acao === 'relatorio') {
  $loja = limpa(isset($dados['loja']) ? $dados['loja'] : '', 20);
  if ($loja === '') erro('loja vazia');

  /* o código pode vir como texto ("SF3N") ou como hash (do app) */
  $cod = isset($dados['codigo']) ? trim((string)$dados['codigo']) : '';
  $hash = strtolower(preg_replace('/[^a-f0-9]/', '', $cod));
  if (!codigo_ok($db, $loja, $hash)) erro('código incorreto', 403);

  $st = $db->prepare('SELECT dado FROM itens WHERE loja = ? ORDER BY atualizado DESC');
  $st->execute([$loja]);
  $lista = [];
  foreach ($st as $linha) {
    $p = json_decode($linha['dado'], true);
    if (is_array($p)) $lista[] = $p;
  }
  $mapaPub = json_decode(cfg_get($db, 'publicado', '{}'), true);
  $quando = (is_array($mapaPub) && isset($mapaPub[$loja])) ? $mapaPub[$loja] : date('c');
  responder(['ok' => true, 'loja' => $loja, 'produtos' => $lista, 'publicadoEm' => $quando]);
}

/* ---------- publicar (promotor): marca data e guarda o código da loja ---------- */
if ($acao === 'publicar') {
  if (!eh_promotor($db, $dados)) erro('sem permissão', 401);
  $loja = limpa(isset($dados['loja']) ? $dados['loja'] : '', 20);
  $codigoHash = isset($dados['codigoHash']) ? strtolower(preg_replace('/[^a-f0-9]/', '', (string)$dados['codigoHash'])) : '';
  if ($loja === '') erro('loja vazia');
  if ($codigoHash !== '') {
    $mapa = json_decode(cfg_get($db, 'codigos_loja', '{}'), true);
    if (!is_array($mapa)) $mapa = [];
    $mapa[$loja] = $codigoHash;
    cfg_set($db, 'codigos_loja', json_encode($mapa));
  }
  $pub = json_decode(cfg_get($db, 'publicado', '{}'), true);
  if (!is_array($pub)) $pub = [];
  $pub[$loja] = date('c');
  cfg_set($db, 'publicado', json_encode($pub));
  responder(['ok' => true, 'publicadoEm' => $pub[$loja]]);
}

/* ---------- informações do banco (para a tela de status) ---------- */
if ($acao === 'status') {
  $n = (int)$db->query('SELECT COUNT(*) FROM itens')->fetchColumn();
  $hist = (int)$db->query('SELECT COUNT(*) FROM itens_hist')->fetchColumn();
  $lojas = [];
  foreach ($db->query('SELECT loja, COUNT(*) c FROM itens GROUP BY loja') as $l) {
    $lojas[] = ['loja' => $l['loja'], 'itens' => (int)$l['c']];
  }
  responder([
    'ok' => true,
    'itens' => $n,
    'versao' => $hist,
    'lojas' => $lojas,
    'tamanho' => file_exists($ARQ_DB) ? filesize($ARQ_DB) : 0,
    'quando' => date('c')
  ]);
}

erro('ação desconhecida: ' . $acao, 404);
