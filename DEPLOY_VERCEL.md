# Hướng dẫn deploy bản demo README.md lên Vercel

Repo này là bản tách riêng từ nhánh `main` của nhóm (`IT3180-Group12/IT3180-Group12-README.md`) để deploy demo trên tài khoản Vercel cá nhân qua **Container Image (`Dockerfile.vercel`)**.

## Bước 1: Tạo cơ sở dữ liệu MySQL cloud miễn phí

Vercel không có sẵn MySQL bên trong container. Hãy tạo 1 database MySQL miễn phí (không cần thẻ tín dụng):

### Khuyên dùng: Aiven for MySQL (Free Plan — MySQL 8.0 thật)
1. Đăng ký tài khoản tại https://aiven.io/
2. Bấm **Create service** → chọn **MySQL** → gói **Free** → region gần Việt Nam (ví dụ: `Singapore` nếu có).
3. Chờ ~2 phút cho service chuyển sang trạng thái **Running**.
4. Vào tab **Overview** và sao chép các thông số:
   - **Host** → `DB_HOST`
   - **Port** → `DB_PORT`
   - **User** → `DB_USERNAME`
   - **Password** → `DB_PASSWORD`
   - **Database name** (mặc định `defaultdb`) → `DB_DATABASE`

### Phương án thay thế: TiDB Cloud Serverless (Free)
1. Đăng ký tại https://tidbcloud.com/ → tạo **Serverless** cluster (region Singapore).
2. Bấm **Connect** để lấy `Host`, `Port` (`4000`), `User`, `Password`, `Database` (`test`).

---

## Bước 2: Import repo lên Vercel

1. Mở https://vercel.com/new
2. Chọn repo cá nhân `nmkakaka/Demo_Readme.md` → **Import**.
3. Mục **Framework Preset**: giữ nguyên **Other** (Vercel sẽ tự phát hiện `Dockerfile.vercel` ở thư mục gốc và build container PHP 8.3 + Apache + Vite).

---

## Bước 3: Khai báo Environment Variables

Trong màn hình cấu hình trước khi bấm Deploy (hoặc **Settings → Environment Variables**), thêm các biến sau:

| Biến | Giá trị |
| --- | --- |
| `APP_NAME` | `README.md` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Chuỗi `base64:...` (tạo bằng `php artisan key:generate --show`) |
| `APP_URL` | URL Vercel của bạn (ví dụ `https://demo-readme-md.vercel.app`) |
| `APP_LOCALE` | `vi` |
| `ADMIN_PASSWORD` | Mật khẩu mạnh cho tài khoản admin (tự đặt, tối thiểu 12 ký tự) |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | Lấy từ Aiven / TiDB |
| `DB_PORT` | Lấy từ Aiven / TiDB |
| `DB_DATABASE` | `defaultdb` (Aiven) hoặc `test` (TiDB) |
| `DB_USERNAME` | Lấy từ Aiven / TiDB |
| `DB_PASSWORD` | Lấy từ Aiven / TiDB |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` |
| `LOG_CHANNEL` | `stderr` |
| `AUTO_MIGRATE` | `true` *(chỉ bật lần deploy đầu)* |
| `AUTO_SEED` | `true` *(chỉ bật lần deploy đầu)* |

> **Lưu ý về `APP_URL`**: lần đầu chưa biết tên miền chính xác, có thể tạm để `https://demo-readme-md.vercel.app`, deploy xong lấy domain thật do Vercel cấp rồi cập nhật lại và redeploy.

---

## Bước 4: Deploy lần đầu & tối ưu khởi động

1. Bấm **Deploy** và chờ Vercel build Docker image (lần đầu mất khoảng 2–4 phút).
2. Khi container chạy lần đầu, `AUTO_MIGRATE=true` và `AUTO_SEED=true` sẽ tự động tạo bảng và seed toàn bộ dữ liệu mẫu (sách, danh mục, ảnh bìa SVG trong `public/images/demo/`, tài khoản).
3. Mở trang web, kiểm tra đăng nhập, xem sách, giỏ hàng, trang quản trị.
4. Sau khi DB đã có đủ dữ liệu, vào **Settings → Environment Variables**, đổi:
   - `AUTO_MIGRATE` = `false`
   - `AUTO_SEED` = `false`
   rồi **Redeploy** để cold start nhanh hơn.

---

## Bước 5: Tài khoản demo & lưu ý kỹ thuật

| Vai trò | Email | Mật khẩu |
| --- | --- | --- |
| Quản trị viên | `admin@bookstore.vn` | Giá trị `ADMIN_PASSWORD` bạn đã đặt |
| Khách hàng 1 | `vana@gmail.com` | `Password@123` |
| Khách hàng 2 | `thib@gmail.com` | `Password@123` |

- **Đăng ký tài khoản mới khi `APP_ENV=production`**: mật khẩu phải dài tối thiểu 12 ký tự, gồm chữ hoa, chữ thường, số, ký tự đặc biệt và không nằm trong danh sách mật khẩu bị lộ.
- **Tải ảnh mới lên (bìa sách, ảnh đại diện)**: hệ thống đã chuyển sang lưu vĩnh viễn trên **Vercel Blob** (store `demo-readme-md-media`, region `sin1`) thông qua biến `BLOB_READ_WRITE_TOKEN` do Vercel tự gắn vào project (`config/filesystems.php` + `App\Services\MediaStorageService`). Trên máy local không có token sẽ tự động dùng disk `public`.

---

## Bước 6: Đồng bộ code mới từ repo nhóm

Khi nhóm merge thêm PR vào `main`, chạy trong thư mục `/home/nmkakaka/Demo_Readme.md` (WSL):

```bash
git pull upstream main
git push origin main
```

Vercel sẽ tự động build lại bản demo mới nhất.
