# Confirmi: AI order confirmation for cash-on-delivery shops

> *Confirmi* sounds the way Tunisian sellers say it: "confirmi", confirm (the order).

In Tunisia, most online orders are paid in cash at the door, and about 30% of them are refused at delivery ([Tunisie Numérique, citing Tayara.tn](https://www.tunisienumerique.com/retours-ecommerce-menace-rentabilite/)). Every refused parcel costs the shop the delivery fee and ties up stock. In Morocco, shops already pay for phone teams that confirm each order before it ships ([YouCan Confirm](https://youcan.shop/en/help/blog/confirm)).

Confirmi does that confirmation with AI, in the language customers actually write: Darija in Latin letters ("Arabizi", like `nheb zouz robe taille M`), Darija in Arabic script, and French.

## What it does

1. **Reads the order.** The seller pastes the customer's Instagram, Facebook or WhatsApp message. Confirmi returns a clean order: name, phone, governorate, address, products from the shop's catalog, quantity, size, colour, total. It says which details are missing.
2. **Scores the refusal risk.** 0 to 100, with every point explained ("2 parcels refused by this number in the network", "no address").
3. **Writes the confirmation message** in Darija (Latin or Arabic script) or French, and opens it in the seller's WhatsApp in one click.
4. **Understands the answer.** "ey behi", "na3am", "ايه" → confirmed; "le", "ma nhebch", "لا" → cancelled; "nbadel el taille" → change requested.
5. **One account per shop.** Each seller signs in and sees only her own orders, products and delivery fee.
6. **Keeps every order** in a list with its status: to confirm, confirmed, change requested, cancelled, delivered, refused.
7. **Learns from deliveries.** After delivery, the seller marks the parcel delivered or refused. That feeds a **shared refusal network**: each new shop makes the score better for every other shop.

## Architecture

```mermaid
flowchart LR
    Seller[Seller screen<br/>React + TypeScript] -->|JSON API| API[Symfony API]
    API --> UC[Use cases<br/>AnalyzeOrderMessage<br/>RecordDeliveryOutcome]
    UC --> Parser{OrderParser}
    Parser --> Rules[Rule-based reader<br/>phones, 24 governorates,<br/>Arabizi, quantities, sizes]
    Parser --> LLM[LLM reader<br/>Gemini or any<br/>OpenAI-compatible model]
    LLM -->|every value is checked| Rules
    UC --> Risk[Explainable risk scorer]
    UC --> Msg[Confirmation message<br/>+ WhatsApp link]
    Risk --> Net[(Shared refusal network<br/>PostgreSQL / SQLite<br/>phone numbers stored as HMAC hashes)]
    UC --> Orders[(Shop orders<br/>status: pending → confirmed → delivered / refused)]
```

The code follows a hexagonal layout (`backend/src`):

| Layer | What lives there |
| --- | --- |
| `Domain` | Pure PHP, no framework: Tunisian phone numbers, the 24 governorates and their spellings, the text normalizer for Arabizi and Arabic, the rule-based order reader, the risk scorer, the confirmation messages, the reply classifier. |
| `Application` | The use cases: shop accounts (sign-up, sign-in, tokens), analysing a message, and a shop's day (receive an order, read the reply, record the delivery). |
| `Infrastructure` | The language-model clients (Gemini, OpenAI-compatible such as a local Ollama model) and the PDO refusal network. |
| `UI/Http` | The Symfony controller. |

### Design choices worth knowing

- **Hybrid AI, never blind trust.** The language model reads free Darija, then every value it returns is checked by the domain: a phone number is kept only if its digits really appear in the message (the model cannot invent one), the governorate must be one of the 24, and prices always come from the shop's catalog. Whatever the model misses is filled in by the rules. If the model is down or out of quota, the rules answer alone.
- **Zero cost by default.** With `LLM_PROVIDER=none`, everything runs on rules and SQLite: no API key, no server, no bill. Turn the model on with a free Gemini key or a model on your own computer.
- **Privacy by design.** The network never stores a phone number, only an HMAC-SHA256 hash keyed with a secret (`PHONE_HASH_SECRET`). Shops share outcomes without sharing customers.
- **Explainable scores.** The weights are a transparent starting point. Once enough outcomes are in the network, they can be learned from the data.

## Run it on your computer

You need PHP 8.3 or newer with Composer, and Node 22.

```bash
# 1. The API (terminal 1)
cd backend
composer install
php -S 127.0.0.1:8000 -t public
# Check it: open http://127.0.0.1:8000/api/health, it should say {"status":"ok"}

# 2. The seller screen (terminal 2)
cd frontend
npm install
npm run dev
# Open http://localhost:5173, create your shop's account, add your products, then press "Exemple"
```

Or with Docker, which also starts PostgreSQL:

```bash
docker compose up
```

Tests:

```bash
cd backend
vendor/bin/phpunit
```

### Turn on the language model (optional, free)

Create `backend/.env.local` (it is not committed):

```bash
LLM_PROVIDER=gemini
LLM_API_KEY=your-key-from-google-ai-studio
PHONE_HASH_SECRET=a-long-random-secret
```

Or a model running on your own computer with [Ollama](https://ollama.com): `LLM_PROVIDER=openai`, `LLM_BASE_URL=http://localhost:11434/v1`, `LLM_MODEL=llama3.1`.

## API

Every route except `health`, sign-up, sign-in and the reply demo needs `Authorization: Bearer <token>`. A shop only ever sees its own orders.

| Method | Path | Body |
| --- | --- | --- |
| `POST` | `/api/auth/register` | `{"email": "...", "password": "...", "shopName": "Amira Style"}` → `{"token": "...", "shop": {...}}` |
| `POST` | `/api/auth/login` | `{"email": "...", "password": "..."}` → `{"token": "...", "shop": {...}}` |
| `POST` | `/api/auth/logout` | |
| `GET` / `PUT` | `/api/shop` | `{"name": "Amira Style", "deliveryFee": 7, "catalog": [{"name": "Robe longue", "price": 79, "aliases": ["robe"]}]}` |
| `POST` | `/api/orders` | `{"message": "...", "language": "darija_latin"}`: reads the order with the shop's own catalog and keeps it. |
| `GET` | `/api/orders` | The shop's orders, newest first. |
| `POST` | `/api/orders/{id}/reply` | `{"reply": "ey behi"}`: reads the customer's answer and moves the status. |
| `POST` | `/api/orders/{id}/delivery` | `{"outcome": "delivered"}` or `"refused"`: closes the order and feeds the network. |
| `POST` | `/api/replies/classify` | `{"reply": "ma nhebch"}`: public demo of the reply reader. |
| `GET` | `/api/health` | |

### Security

- Passwords are stored with `password_hash` (bcrypt today, upgraded automatically when PHP's default gets stronger).
- A session is a random 256-bit token, valid 30 days. Only its SHA-256 hash is stored, so a copy of the database cannot be used to sign in.
- Sign-in gives the same answer, in the same time, whether the email exists or not.
- Delivery outcomes can only be recorded on a shop's own orders, so nobody can fill the network with fake refusals from outside.
- Still to do before going public: limiting sign-in attempts, password reset by email, and HTTPS on the server.

## Next steps

- Send and receive confirmations automatically through the WhatsApp Business Cloud API, instead of one click per order.
- Connect Tunisian delivery companies, so outcomes are recorded without the seller clicking.
- Learn the risk weights from the network's real outcomes.
- Voice confirmation calls in Darija for customers who do not answer messages.

## The glasses try-on demo

This repository used to hold a virtual glasses try-on demo. It is kept, unchanged, in the [`glasses-demo`](../../tree/glasses-demo) branch.
