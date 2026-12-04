# Akses API Absensi

Daftar endpoint tersedia di [API_ENDPOINTS.md](API_ENDPOINTS.md).

API Absensi dapat diakses dari jaringan luar selama domain production menggunakan HTTPS dan route `/api` tidak diblokir firewall/WAF. CORS hanya berlaku untuk browser; bot atau backend tetap dapat mengakses API secara langsung.

## Header client wajib

Saat autentikasi Synapse aktif, seluruh route API memerlukan system client yang valid:

```http
X-Client-Key: <username-system-user>
Accept: application/json
```

`X-Client-Key` adalah identitas client, bukan secret. Jangan menganggap header ini sebagai satu-satunya autentikasi untuk endpoint privat.

## Akses aplikasi/user

User login melalui `POST /api/auth/login`. Password pada payload mengikuti enkripsi credential Synapse menggunakan `secret_key` milik system client. Setelah login berhasil, kirim token opaque yang diterima:

```http
X-Client-Key: <username-system-user>
Authorization: Bearer <user-token>
Accept: application/json
```

Endpoint privat dilindungi `auth:api`; sebagian endpoint juga memakai `auth.useronly`, permission/ACL, dan rate limit.

## Akses bot/server-to-server

Gunakan system user khusus untuk setiap bot:

1. Buat system user dari menu System User.
2. Simpan `username` sebagai `X-Client-Key` dan `secret_key` di secret manager.
3. Isi whitelist IP system user bila bot mempunyai IP statis.
4. Generate token API system user dari menu yang sama. Token yang dihasilkan adalah secret Bearer; jangan commit ke repository.
5. Panggil hanya endpoint yang memang diizinkan untuk host-to-host.

Contoh request bot:

```bash
curl 'https://<domain-absensi>/api/integration/v1/applications/today' \
  --header 'Accept: application/json' \
  --header 'X-Client-Key: <username-system-user>' \
  --header 'Authorization: Bearer <system-user-token>'
```

Middleware memverifikasi bahwa owner Bearer token adalah system user yang sama dengan `X-Client-Key`. Bila whitelist IP diisi, sumber request juga harus cocok. Endpoint contoh di atas secara eksplisit memakai `auth:api`, `auth.h2honly`, dan rate limit. Data yang terlihat tetap mengikuti ACL/role system user. Untuk endpoint bot baru, gunakan pola yang sama; untuk endpoint khusus user, tambahkan `auth.useronly`.

`secret_key` tidak perlu dan tidak boleh dikirim sebagai query parameter. Secret tersebut dipakai oleh mekanisme enkripsi credential Synapse. Pada operasi harian bot cukup mengirim client key dan Bearer token.

## Integrasi Absensi ke MyETask

SSO user Absensi ke MyETask menyimpan token upstream dalam bentuk terenkripsi. Base URL server berada di environment:

```dotenv
ETASK_BASE_URL=https://<domain-myetask>/api
```

`ETASK_CLIENT_ID` dan `ETASK_CLIENT_SECRET` tersedia sebagai slot konfigurasi, tetapi alur SSO user saat ini tidak menggunakannya. Untuk bot yang langsung mengakses MyETask, gunakan OAuth2 Client Credentials sebagaimana dijelaskan pada dokumentasi MyETask dan simpan secret di secret manager/deployment environment.

## Checklist production

- Wajib HTTPS; jangan menerima token atau secret melalui query string.
- Set `CORS_ALLOWED_ORIGINS` ke origin frontend yang benar, bukan `*`.
- Buat system user dan token terpisah per bot agar audit, revoke, dan rotasi terisolasi.
- Aktifkan whitelist IP untuk bot dengan egress IP statis dan tambahkan pembatasan di firewall/WAF.
- Rotasi token dan `secret_key` bila bocor; setelah rotasi, hentikan token lama.
- Jangan membuka endpoint CRUD bot tanpa middleware `auth.h2honly` dan ACL yang sesuai.
