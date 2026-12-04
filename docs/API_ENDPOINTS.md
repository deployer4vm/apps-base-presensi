# Daftar Endpoint API Absensi

Dokumen ini mencatat API bisnis yang terdaftar pada aplikasi Absensi dan kelompok API administrasi internal Synapse. Ganti `<ABSENSI_BASE_URL>` dengan domain deployment yang digunakan.

## Header dasar

Ketika autentikasi Synapse aktif, seluruh request `/api/*`, termasuk endpoint tanpa Bearer token, harus membawa system client yang valid:

```http
Accept: application/json
X-Client-Key: <username-system-client>
```

Endpoint privat juga membutuhkan:

```http
Authorization: Bearer <token>
```

## Jenis akses

| Kode | Persyaratan |
|---|---|
| Client | `X-Client-Key`; tidak membutuhkan Bearer token. |
| User | `X-Client-Key` dan Bearer token user. |
| User-only | Token user; token system user/H2H ditolak. |
| H2H | `X-Client-Key` dan Bearer token system user yang cocok, serta whitelist IP bila diaktifkan. |
| ACL | Token valid dan role/ACL yang sesuai. |

## Integrasi bot/H2H yang didukung

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `GET` | `/api/integration/v1/applications/today` | H2H + ACL, 60 request/menit | Daftar pengajuan hari ini untuk integrasi server-to-server. |

Ini adalah endpoint yang secara eksplisit menjadi kontrak API bot. Jangan menganggap endpoint user atau administrasi internal otomatis aman untuk bot.

## Login dan autentikasi Absensi

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `POST` | `/api/auth/login` | Client | Login user Absensi. Credential mengikuti enkripsi Synapse. |
| `POST` | `/api/auth/logout` | User | Logout/mencabut token. |
| `POST` | `/api/auth/token/validate` | User | Memvalidasi token aktif. |
| `POST` | `/api/auth/change_role/{role_code}` | User | Mengganti role aktif. |
| `POST` | `/api/auth/pin/validate` | User | Memvalidasi PIN. |
| `POST` | `/api/auth/update/firebase/token` | User | Memperbarui Firebase token. |
| `POST` | `/api/auth/forgotpassword` | Client | Memulai reset password. |
| `POST` | `/api/auth/register` | Client | Registrasi; hanya tersedia bila konfigurasi registrasi mengizinkan. |

Konfigurasi layar autentikasi dapat dibaca menggunakan `GET` pada endpoint berikut dengan akses Client:

- `/api/user/auth-config`
- `/api/user/auth-config/login`
- `/api/user/auth-config/registration`
- `/api/user/auth-config/password`
- `/api/user/auth-config/otp`
- `/api/user/auth-config/pin`

## SSO eTask

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `POST` | `/api/employee/etask/login` | Client, rate limit | Memulai login ke MyETask. |
| `POST` | `/api/employee/etask/verify` | Client, rate limit | Memverifikasi OTP/2FA MyETask. |
| `POST` | `/api/employee/etask/verify-login` | Client, rate limit | Alias verifikasi login MyETask. |
| `POST` | `/api/employee/etask/send-otp` | Client, rate limit | Mengirim ulang OTP MyETask. |
| `POST` | `/api/employee/etask/exchange` | Bearer token MyETask, rate limit | Menukar token MyETask menjadi sesi/token Absensi. |
| `POST` | `/api/employee/etask/syncUser` | User, 2 request/menit | Sinkronisasi user MyETask ke Absensi. |

## Dashboard dan presensi

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `GET` | `/api/dashboard/absence/today` | User | Presensi user hari ini dari MyETask. |
| `GET` | `/api/dashboard/absence/today-list` | User | Daftar presensi hari ini dari MyETask. |
| `POST` | `/api/dashboard/presence` | User, rate limit | Check-in melalui proxy MyETask. |
| `POST` | `/api/dashboard/presence/checkout` | User, rate limit | Check-out melalui proxy MyETask. |

Empat endpoint dashboard membutuhkan sesi MyETask yang sudah ditautkan ke token Absensi.

## Pengajuan/application

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `GET` | `/api/application` | User + ACL/self-service | Daftar pengajuan. |
| `POST` | `/api/application` | User + ACL/self-service | Membuat pengajuan. |
| `GET` | `/api/application/{id}` | User + ACL/pemilik | Detail pengajuan. |
| `POST`, `PUT` | `/api/application/{id}` | User + ACL/pemilik | Memperbarui pengajuan. |
| `DELETE` | `/api/application/{id}` | User + ACL/pemilik | Menghapus pengajuan. |
| `GET` | `/api/application/today` | User + ACL/self-service | Pengajuan hari ini. |
| `GET` | `/api/application/count` | User | Ringkasan jumlah pengajuan/presensi. |
| `GET` | `/api/application/laporan` | User + ACL | Laporan pengajuan. |
| `GET` | `/api/application/attachment/{id}/{index?}` | User + ACL/pemilik | Mengunduh attachment privat. |
| `GET` | `/api/application/export` | User + ACL | Memulai/mengunduh export pengajuan. |
| `GET` | `/api/application/export/status` | User + ACL | Status export pengajuan. |
| `GET` | `/api/application/export/laporan` | User + ACL | Export laporan. |
| `GET` | `/api/application/export/laporan/status` | User + ACL | Status export laporan. |

## Pegawai

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `GET` | `/api/employee` | User + ACL | Daftar pegawai. |
| `POST` | `/api/employee` | User + ACL | Membuat pegawai. |
| `GET` | `/api/employee/{id}` | User + ACL | Detail pegawai. |
| `PUT` | `/api/employee/{id}` | User + ACL | Memperbarui pegawai. |
| `DELETE` | `/api/employee/{id}` | User + ACL | Menghapus pegawai. |

## Master data

Resource master berikut menyediakan operasi CRUD dengan autentikasi dan ACL:

| Resource | Endpoint dasar | Method |
|---|---|---|
| Agenda | `/api/master/agenda` | `GET`, `POST`, `GET /{id}`, `PUT /{id}`, `DELETE /{id}` |
| Jenis izin | `/api/master/permission` | `GET`, `POST`, `GET /{id}`, `PUT /{id}`, `DELETE /{id}` |
| Shift | `/api/master/shift` | `GET`, `POST`, `GET /{id}`, `PUT /{id}`, `DELETE /{id}` |
| Tipe shift | `/api/master/shift/type` | `GET`, `POST`, `GET /{id}`, `PUT /{id}`, `DELETE /{id}` |

## System endpoint

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `GET` | `/api/sys/lang` | Client | Kamus bahasa UI. |
| `GET` | `/api/sys/tenant/active` | Client | Tenant aktif. |
| `GET` | `/api/sys/config/access` | Client | Status access configuration. |
| `PUT` | `/api/sys/config/access` | User + ACL | Membuka/mengubah access configuration. |
| `GET`, `POST` | `/api/sys/config` | User + ACL | Membaca atau memperbarui konfigurasi. |
| `GET` | `/api/sys/tenant` | User + ACL | Daftar tenant. |
| `GET` | `/api/sys/tenant/group` | User + ACL | Daftar tenant group. |
| `GET` | `/api/sys/postref` | User | Membuat/mengambil post reference. |
| `GET` | `/api/sys/editor/filemanager` | User-only | File manager editor. |
| `POST` | `/api/sys/editor/upload` | User-only | Upload editor. |

## User self-service

| Method | Endpoint | Akses | Kegunaan |
|---|---|---|---|
| `PUT`, `POST` | `/api/user/profile` | User-only | Memperbarui profil sendiri. |
| `GET` | `/api/user/check-auth/user` | User-only | Memeriksa user login. |
| `POST` | `/api/user/send-otp` | User-only | Mengirim OTP profil. |
| `POST` | `/api/user/validate-otp` | User-only | Memvalidasi OTP profil. |
| `GET` | `/api/user/notification` | User-only | Daftar notifikasi. |
| `GET`, `DELETE` | `/api/user/notification/{notificationId}` | User-only | Detail atau hapus notifikasi. |
| `POST` | `/api/user/notification/{notificationId}/read` | User-only | Tandai sudah dibaca. |
| `POST` | `/api/user/notification/{notificationId}/unread` | User-only | Tandai belum dibaca. |
| `POST` | `/api/user/notification/read` | User-only | Tandai banyak notifikasi sudah dibaca. |
| `POST` | `/api/user/notification/unread` | User-only | Tandai banyak notifikasi belum dibaca. |
| `GET` | `/api/user/notification/type` | User-only | Daftar tipe notifikasi. |

## API administrasi internal Synapse

Route berikut terdaftar tetapi merupakan API panel administrasi/internal. Semuanya membutuhkan token dan ACL yang sesuai; jangan diberikan sebagai kontrak API global kepada bot umum.

| Kelompok | Endpoint dasar | Operasi |
|---|---|---|
| User | `/api/user`, `/api/user/{id}` | List, create, read, update, delete, ban/unban, password, avatar, verification mail. |
| User group | `/api/user/group` | CRUD. |
| Role | `/api/user/role` | CRUD. |
| Role group | `/api/user/role/group` | CRUD. |
| Role level group | `/api/user/role/level-group` | CRUD. |
| Data rule | `/api/user/role/datarule` | CRUD. |
| System role | `/api/user/rolesystem` | CRUD. |
| System user/H2H | `/api/user/usersystem` | CRUD dan `/{id}/generate_token`. |
| Dashboard config | `/api/user/config/dashboard` | CRUD dan template dashboard. |
| Broadcast | `/api/user/broadcast` | List dan kirim broadcast. |
| User export | `/api/user/export` | Export dan cek status. |
| Authenticator request | `/api/user/authenticator-request` | List, create, verify, grant, dan reject permintaan autentikasi. |
| Tenant config | `/api/user/config/tenant` | Membaca konfigurasi tenant untuk user/admin. |
| Tenant manager | `/api/apps-manager/tenant` | CRUD, reset, dan reset-all. |
| Tenant group | `/api/apps-manager/tenant/group` | CRUD. |
| System resource | `/api/apps-manager/system-resource` | CRUD. |
| Apps Manager language | `/api/apps-manager/language/general`, `/api/apps-manager/language/pertenant` | Membaca resource bahasa. |
| Module configurator | `/api/configurator/module` | CRUD modul. |

Saat dokumen ini dibuat, Laravel mendaftarkan 174 route di bawah `/api/*`: 157 route membutuhkan `auth:api`, 19 route juga user-only, dan 1 route khusus H2H. Jumlah route dapat berubah mengikuti package Synapse dan konfigurasi modul.

## Catatan keamanan

- `X-Client-Key` adalah identitas client, bukan pengganti Bearer token.
- Gunakan system user dan token berbeda untuk setiap bot.
- Aktifkan whitelist IP untuk integrasi dengan egress IP statis.
- Jangan membuka API administrasi internal untuk internet tanpa ACL, firewall/WAF, dan kebutuhan bisnis yang jelas.
- Daftar aktual dapat diperiksa dengan `php artisan route:list --path=api -v`.

