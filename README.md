# EDIJALME — Roteiro de visitas + Relatório de validade

App em **um único arquivo** (`index.html`): roteiro de visitas por dia da semana e relatório de produtos com foto, quantidade, validade, alertas de vencimento, QR Code no PDF e link público.


---

## 0. Senha de acesso (login)

Ao abrir o app pela primeira vez aparece a tela **Entrar**.

- **Senha padrão: `1234`** — entre e troque na hora.
- Troca: barra abaixo das abas → **Criar senha** (pede a senha atual, a nova e a confirmação).
- A opção **“Manter conectado neste aparelho”** evita digitar a senha toda vez.
- **Sair** (na mesma barra) volta para a tela de entrada.

A senha fica guardada no aparelho como **hash** (nunca em texto). Cada celular tem a sua — se trocar de aparelho, a senha volta a ser a padrão `1234`.

> ⚠️ A senha é uma **trava de tela**, não criptografia: serve para colega/curioso não abrir o app. Quem tem o arquivo e conhecimentos técnicos consegue ler os dados.

---

## 0.1 Código de acesso por loja

Cada loja tem um **código** (ex.: `SF3N`) que aparece no cartão **🔗 Link público do relatório**, em “Código de acesso”. Botões **Copiar** e **Novo** (gera outro; o antigo deixa de valer).

- Quem recebe o link `?r=1&loja=775` **vê a tela “Acesso do cliente”** e precisa digitar o código.
- O código vale para a sessão daquele navegador (não pede toda hora).
- **O promotor pode digitar a senha do app** no lugar do código para entrar em modo edição.
- O site gerado (`⬇ Gerar site + fotos`) já sai com o código em cada pasta de loja — inclusive na `index.html` da loja e no `app.html`.

⚠️ Limite importante: como o site é estático, o código é uma **barreira simples** (impede o acesso casual), não segurança forte.


---

## 0.2 Banco de dados na hospedagem (SQLite)

Os produtos podem ficar salvos **no servidor**, não só no celular.

**Como ligar (1 vez):**
1. Hospede a pasta **com o arquivo `api.php`** junto do `index.html`.
   A hospedagem precisa ter **PHP 7.4+ com SQLite** (quase todas têm: Hostinger, HostGator, Locaweb, InfinityFree, KingHost, Hostoo…).
2. Abra o app e entre com a senha. O app testa o `api.php` sozinho e mostra o selo:
   - 🟢 **Banco de dados: conectado** → está salvando no servidor
   - 🟡 **Banco de dados: não encontrado** → o `api.php` não subiu (ou a hospedagem não tem PHP) e os dados ficam só no aparelho
3. Na primeira vez o banco `dados/dados.sqlite` é criado sozinho, com a **mesma senha do app**.

**O que fica no servidor:** produtos (com foto), marcações de “retirado da loja”, códigos das lojas (só o hash) e o histórico de cada alteração (`itens_hist`, para conferir depois).

**O que muda na prática:**
- Trocar de celular não perde nada — entrou com a senha, os produtos vêm do banco.
- O link/QR de cada loja passa a mostrar **o que está no servidor**, e o código da loja é conferido lá (não no navegador).
- Sem internet o app continua funcionando e envia quando a conexão volta.
- A senha não fica em texto no servidor: só o hash (bcrypt).

**Arquivos que importam:**
```
index.html   ← o app
api.php      ← back-end (PHP + SQLite)
dados/       ← criada sozinha: dados.sqlite (produtos) — NÃO apague
```

> ⚠️ Hospedagem **só estática** (Netlify, Vercel, GitHub Pages, Firebase Hosting) **não roda PHP** — nesses casos o app fica no modo “só neste aparelho”.

---

## 1. Como hospedar (escolha uma opção)

### Opção A — Netlify Drop (mais rápido, 1 minuto)
1. Acesse **https://app.netlify.com/drop**
2. Arraste **esta pasta inteira** (ou só o `index.html`)
3. Pronto: sai um link tipo `https://edijalme.netlify.app`
4. Para atualizar depois: arraste a pasta de novo.

### Opção B — GitHub Pages (grátis e permanente)
```bash
git init
git add index.html .nojekyll README.md
git commit -m "App Edijalme"
git branch -M main
git remote add origin https://github.com/SEU-USUARIO/edijalme.git
git push -u origin main
```
Depois: **Settings → Pages → Source: Deploy from a branch → main / (root) → Save**.
Link fica: `https://SEU-USUARIO.github.io/edijalme/`

### Opção C — Vercel
1. **https://vercel.com/new** → importe o repositório (ou arraste a pasta)
2. Framework: **Other** · Build: vazio · Output: `.`
3. Link: `https://edijalme.vercel.app`

> Não precisa de servidor nem banco de dados. Todos os arquivos são estáticos.
> O `roteiro-visitas.html` é só um atalho antigo que redireciona para o `index.html`.

---

## 2. Link público do relatório (para compartilhar)
---

## 2. Link público — por loja

Aba **🧾 Relatório de produtos** → cartão **🔗 Link público do relatório**:

1. Escolha a **loja** na caixa de seleção (ou “Todas as lojas”).
2. Toque em **Publicar loja** (publica só os produtos daquela loja).
3. Use **Copiar link** / **WhatsApp** / **Abrir**.

O link fica assim: `https://seu-site/?r=1&loja=775`

Quem abre **vê apenas aquela loja**, em modo leitura: sem cadastro, sem edição, sem abas — com fotos, alertas, contadores e botão de PDF. O filtro de loja aparece travado.

> Cada loja publicada fica guardada separadamente no navegador de quem publicou.
> Para abrir em qualquer celular, use o **gerador de site** (item 3) ou o backup `.json`.

---

## 3. Gerar site + pasta de fotos (recomendado para hospedar)

Botão **⬇ Gerar site + fotos** (no mesmo cartão). Ele baixa um `.zip` com:

```
site-validades/
├── index.html .................. lista de lojas com link para cada uma
├── app.html .................... o app completo (edição)
├── COMO-PUBLICAR.txt ........... instruções
├── fotos/ ...................... PASTA REAL de imagens, separada por loja
│   ├── loja-775-varejao-de-alimentos/leite-condensado-395g.jpg
│   └── loja-665-supermercado-arcomi/queijo-coalho-500g.jpg
├── loja-775-varejao-de-alimentos/
│   ├── index.html .............. página própria da loja (só leitura, com as fotos)
│   ├── dados.js ................ produtos daquela loja
│   └── app.html ................ o app abrindo só os dados dessa loja
└── loja-665-supermercado-arcomi/...
```

**Como usar:** descompacte e envie a pasta `site-validades` para a hospedagem (Netlify Drop, GitHub Pages, Vercel).
Depois é só compartilhar:
- `https://seu-site/loja-775-varejao-de-alimentos/` → página daquela loja
- `https://seu-site/` → índice com todas as lojas

As fotos são **reduzidas para 1200 px em JPG** antes de irem para a pasta, então o site fica leve.

> O QR Code do PDF aponta para o link público (`?r=1&loja=CODIGO`).
> Se preferir que o QR leve direto para a página estática, use no PDF o link da loja.



---

## 3. QR Code no PDF

O PDF gerado em **🖨️ PDF** traz um **QR Code no canto superior direito** que aponta para o link público.
No papel: a pessoa aponta a câmera, abre o relatório no celular e vê as fotos em tamanho real.

- O QR é gerado **dentro do próprio arquivo** (biblioteca MIT `qrcode-generator` embutida) — funciona offline.
- O endereço aparece embaixo do QR para quem preferir digitar.
- Testado: o QR do PDF decodifica corretamente (`https://.../index.html?r=1`).

---

## 4. Se quiser link que abre em qualquer celular

O app foi feito para funcionar **sem internet e sem cadastro**, por isso os dados ficam no aparelho.
Para compartilhar em qualquer aparelho, use o **gerador de site** (item 3) ou o **Backup .json** (📤 Enviar resumo / 💾 Backup / 📥 Importar JSON).

---

## 5. Arquivos

| Arquivo | Para que serve |
|---|---|
| `index.html` | O app completo (HTML + CSS + JS, QR embutido) |
| `roteiro-visitas.html` | Redireciona para `index.html` (nome antigo) |
| `.nojekyll` | Necessário no GitHub Pages para não processar como Jekyll |
| `netlify.toml` | Configuração de publicação estática no Netlify |
| `exemplo-como-fica-o-pdf.pdf` | Modelo do PDF gerado (com QR no canto) |
| `netlify.toml` / `.nojekyll` | Ajustes de hospedagem |
| `baixar.html` | Página de download dos arquivos |
| `api.php` | Back-end PHP + SQLite (salva os dados na hospedagem) |
| `uploads/` | PDF original do roteiro (não precisa publicar) |

---

## 6. Dicas de uso no celular

- **Android/Chrome:** menu ⋮ → **Adicionar à tela inicial** → vira ícone de app.
- **iPhone/Safari:** compartilhar → **Adicionar à Tela de Início**.
- A câmera abre direto no cadastro do produto (campo “Tirar foto”).
- **Publicar** de novo sempre que atualizar o relatório, para o link e o QR mostrarem a versão nova.
