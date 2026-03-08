# Supabase setup for Pyri auth

The Pyri app uses Supabase for **sign in** and **sign up** with:

- **Email + password**
- **Google** (OAuth)
- **GitHub** (OAuth)

Follow these steps so login/signup work.

---

## 1. Create a Supabase project

1. Go to [supabase.com](https://supabase.com) and sign in.
2. **New project** → choose org, name (e.g. `pyri`), database password, region.
3. Wait for the project to be ready.

---

## 2. Get API keys

1. In the Supabase dashboard: **Project Settings** (gear) → **API**.
2. Copy:
   - **Project URL**
   - **anon public** key (under "Project API keys").
3. In the Pyri repo, copy `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
4. In `.env`, set:
   - `VITE_SUPABASE_URL` = your Project URL
   - `VITE_SUPABASE_ANON_KEY` = your anon public key

Do not commit `.env` (it should be in `.gitignore`). The anon key is safe for frontend use; keep the `service_role` key server-side only if you use it later.

---

## 3. Enable Auth providers

In Supabase: **Authentication** → **Providers**.

### Email (default)

- **Email** is usually already enabled.
- Optional: under **Email**, turn off "Confirm email" for local dev (otherwise users must click the confirmation link before signing in).

### Google

1. **Google** → Enable.
2. Create OAuth credentials:
   - [Google Cloud Console](https://console.cloud.google.com/) → **APIs & Services** → **Credentials**.
   - **Create credentials** → **OAuth client ID**.
   - Application type: **Web application**.
   - Authorized JavaScript origins: add:
     - `http://localhost:5173` (Vite dev)
     - Your production URL (e.g. `https://pyri.com`).
   - Authorized redirect URIs: add:
     - `https://<YOUR_SUPABASE_PROJECT_REF>.supabase.co/auth/v1/callback`  
       (find the exact URL in Supabase **Authentication** → **URL Configuration** → "Redirect URLs" or the Google provider setup.)
3. Copy **Client ID** and **Client secret** into Supabase **Google** provider and save.

### GitHub

1. **GitHub** → Enable.
2. Create a GitHub OAuth App:
   - GitHub → **Settings** → **Developer settings** → **OAuth Apps** → **New OAuth App**.
   - Homepage URL: `http://localhost:5173` (or your production URL).
   - Authorization callback URL:  
     `https://<YOUR_SUPABASE_PROJECT_REF>.supabase.co/auth/v1/callback`
3. Copy **Client ID** and generate a **Client secret**; put both in Supabase **GitHub** provider and save.

---

## 4. Redirect URLs in Supabase

In Supabase: **Authentication** → **URL Configuration**.

- **Site URL**: your app’s main URL (e.g. `http://localhost:5173` for dev, or `https://yourdomain.com` for prod).
- **Redirect URLs**: add every URL where users can land after login (Supabase will only redirect to these). For example:
  - `http://localhost:5173`
  - `http://localhost:5173/`
  - Your production URL and `https://yourdomain.com/`

After OAuth, Supabase redirects back to your app with the session; the Pyri app uses that to log the user in.

---

## 5. Run the app

```bash
npm run dev
```

- Open `http://localhost:5173`.
- Use **Sign In** / **Sign up** in the header.
- Test email signup/signin and Google/GitHub if you configured them.

---

## Summary checklist

| Step | What you need |
|------|----------------|
| Supabase project | Project URL + anon key in `.env` |
| Email auth | Enabled by default; optional: confirm email off for dev |
| Google | Google Cloud OAuth client ID + secret; redirect URI = Supabase callback URL |
| GitHub | GitHub OAuth App client ID + secret; callback URL = Supabase callback URL |
| Redirect URLs | Site URL + Redirect URLs in Supabase (localhost + production) |

If something doesn’t work, check the browser console and Supabase **Authentication** → **Users** and **Logs** for errors.
