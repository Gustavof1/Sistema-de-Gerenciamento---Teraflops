# Antes de publicar: substitua os placeholders

Tudo que precisa dos dados reais da empresa está marcado com `[[ ]]` ou com
`XXXX`. Procure por `[[` no `site/index.html` para achar rápido.

---

## Obrigatório — o site fica errado sem isso

| O que | Onde aparece | Valor atual |
|---|---|---|
| **Telefone / WhatsApp** | `site/index.html` — 6 lugares | `55319XXXXXXXX` e `(31) 9XXXX-XXXX` |
| **Endereço** | `site/index.html` — contato + JSON-LD | `[[RUA E NÚMERO]]`, `[[CEP]]` |
| **Bairro** | `site/index.html` — seção de atendimento | `[[BAIRRO]]` |
| **CNPJ** | `site/index.html` — rodapé | `[[CNPJ]]` |
| **Coordenadas** | `site/index.html` — meta geo + JSON-LD | `-19.9386, -43.9382` (centro de BH) |

### O número do WhatsApp

O formato do link é `https://wa.me/55DDNNNNNNNNN` — sem `+`, sem espaço, sem
traço. Para `(31) 98888-7777` fica `https://wa.me/5531988887777`.

Substitua todas as ocorrências de uma vez:

```bash
cd site
sed -i 's/55319XXXXXXXX/5531988887777/g; s/(31) 9XXXX-XXXX/(31) 98888-7777/g' index.html
```

### As coordenadas

Abra o Google Maps no endereço da loja, clique com o botão direito no ponto
exato e copie os números. Eles aparecem em três lugares: as metatags `geo.position`
e `ICBM`, e o bloco `geo` do JSON-LD. **Os três precisam bater.**

---

## Recomendado

| O que | Onde | Observação |
|---|---|---|
| **Redes sociais** | JSON-LD, campo `sameAs` | `[[INSTAGRAM]]`, `[[FACEBOOK]]`. Se não tiver, apague as linhas — melhor ausente que apontando para lugar nenhum. |
| **Horário** | JSON-LD `openingHoursSpecification` + seção de contato | Hoje: seg-sex 9h-18h, sáb 9h-13h |
| **Imagem de compartilhamento** | `site/assets/img/og-teraflops.jpg` | Gerei uma provisória. Troque por uma foto real da bancada ou de um PC montado — converte muito melhor no WhatsApp. |
| **Logo** | `site/assets/img/favicon.svg` e ícones PNG | Os atuais são um "T" genérico. |
| **Bairros atendidos** | seção `#atendimento` | Ajuste para os que você realmente atende. Prometer o que não cumpre gera avaliação ruim, e avaliação pesa mais no ranking local que a página. |

---

## Cuidados que valem dinheiro

**Não invente avaliações.** É tentador adicionar `aggregateRating` ao JSON-LD
para aparecer com estrelas na busca. Marcar avaliação que não existe viola as
diretrizes de dados estruturados do Google e rende penalização manual — o site
some dos resultados. Quando tiver avaliações reais no Google Meu Negócio, aí
sim vale marcar.

**Prazos e garantia.** O texto promete diagnóstico em 24h e garantia de 90
dias. Os 90 dias são o mínimo legal do CDC para serviço, então isso está
seguro. As 24h são uma promessa comercial sua — se não conseguir cumprir,
mude o texto antes de publicar.

**Preços.** Não há nenhum preço fixo no site, de propósito: valor de placa de
vídeo e memória muda toda semana, e página desatualizada gera atrito no
atendimento. Se um dia quiser publicar tabela, use a página de orçamento do
sistema em vez do HTML estático.

---

## Depois de trocar tudo

```bash
# Confira que não sobrou nenhum placeholder
grep -n '\[\[' site/index.html
grep -n 'XXXX' site/index.html
```

Os dois comandos precisam voltar vazios.

Em seguida, valide os dados estruturados antes de publicar — é grátis e evita
descobrir o erro semanas depois:

- <https://search.google.com/test/rich-results>
- <https://validator.schema.org>

---

## Dados da empresa no sistema

Os mesmos dados aparecem nos documentos gerados pelo painel (OS, orçamento,
recibo). Ficam em **Configurações**, ou direto na tabela `settings`:

```
empresa.nome, empresa.cnpj, empresa.telefone, empresa.whatsapp,
empresa.email, empresa.endereco, empresa.cidade, empresa.uf,
os.garantia_dias, os.prazo_padrao_dias
```
