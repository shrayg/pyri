# Google & GitHub login setup

Your Supabase URL and publishable key are already in `.env`. To enable **Google** and **GitHub** sign-in, configure the providers below. No extra env vars are needed for OAuth—you paste the credentials into the Supabase dashboard.

---

## 1. Supabase redirect URL (use this in both Google and GitHub)

Your Supabase auth callback URL is:

```
https://cvtjsbistdhxthnqyvxr.supabase.co/auth/v1/callback
```

You will use this exact URL as the **redirect/callback** URL in both Google Cloud and GitHub.

---

## 2. Google Cloud Console

1. Go to [Google Cloud Console](https://console.cloud.google.com/).
2. Create or select a project (e.g. "Pyri").
3. Open **APIs & Services** → **Credentials**.
4. Click **Create credentials** → **OAuth client ID**.
5. If asked, set **Application type** to **Web application** and configure the OAuth consent screen (app name, support email).
6. Under **Authorized JavaScript origins** add:
   - `http://localhost:5173`
   - Your production URL when you have one (e.g. `https://yourdomain.com`)
7. Under **Authorized redirect URIs** add:
   - `https://cvtjsbistdhxthnqyvxr.supabase.co/auth/v1/callback`
8. Click **Create**. Copy the **Client ID** and **Client secret**.

**In Supabase:**

1. **Authentication** → **Providers** → **Google** → Enable.
2. Paste **Client ID** and **Client secret**.
3. Save.

---

## 3. GitHub OAuth

1. Go to [GitHub → Settings → Developer settings → OAuth Apps](https://github.com/settings/developers).
2. Click **New OAuth App**.
3. Fill in:
   - **Application name:** Pyri (or any name).
   - **Homepage URL:** `http://localhost:5173` (or your production URL).
   - **Authorization callback URL:**  
     `https://cvtjsbistdhxthnqyvxr.supabase.co/auth/v1/callback`
4. Click **Register application**.
5. On the app page, click **Generate a new client secret** and copy the **Client ID** and **Client secret**.

**In Supabase:**

1. **Authentication** → **Providers** → **GitHub** → Enable.
2. Paste **Client ID** and **Client secret**.
3. Save.

---

## 4. Supabase URL configuration

In Supabase: **Authentication** → **URL Configuration**.

- **Site URL:** `http://localhost:5173` (for local dev). Change to your production URL when you deploy.
- **Redirect URLs:** Add:
  - `http://localhost:5173`
  - `http://localhost:5173/`
  - Add your production URL and `https://yourdomain.com/` when you deploy.

---

## 5. Restart and test

1. Restart the dev server so `.env` is loaded:
   ```bash
   npm run dev
   ```
2. Open `http://localhost:5173` → **Sign In** or **Sign up**.
3. Try **Continue with Google** and **Continue with GitHub** after saving the credentials in Supabase.

---

## Env summary

- **Already in `.env`:**  
  `VITE_SUPABASE_URL`, `VITE_SUPABASE_ANON_KEY` (your publishable key).
- **Do not put in frontend:**  
  Your **secret** key (`sb_secret_...`) must only be used on the server (e.g. backend or Supabase Edge Functions), never in the browser or in `.env` in the frontend repo.
- **Google/GitHub:**  
  Configured only in the Supabase dashboard (Providers). No extra env vars needed in the Pyri app.
