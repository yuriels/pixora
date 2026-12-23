# Pixora

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#环境要求)
[![SQLite](https://img.shields.io/badge/Database-SQLite-003B57?logo=sqlite&logoColor=white)](#技术栈)
[![No Build Step](https://img.shields.io/badge/build-none-2ea44f)](#技术栈)
[![Release](https://img.shields.io/github/v/release/yuriels/pixora?display_name=tag)](https://github.com/yuriels/pixora/releases)

Pixora 是一个轻量、零依赖的自托管多用户图床，基于原生 PHP 8.2+ 与 SQLite。无需 Composer、Node.js、Redis 或 Docker，上传后运行网页安装向导即可使用。

默认使用本地存储，也可在后台切换到阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云或 S3 兼容对象存储。配置、数据库和备份均位于站点根目录之外，站点只需暴露 `public/`。

最新版本与更新说明见 [GitHub Releases](https://github.com/yuriels/pixora/releases)。

## 功能特性

- **多用户与权限**：单管理员 + 多普通用户；管理员使用 `/app` 后台，普通用户使用 `/u` 工作台，图片按账号隔离。
- **上传与处理**：点击选择、拖拽、`Ctrl + V` 粘贴截图、多文件队列与失败重试；支持 JPG、PNG、WebP、GIF。`fileinfo` + `getimagesize` 双重校验真实类型，重新编码清除 EXIF 等元数据并生成缩略图；拒绝 SVG、HTML、PHP 等非图片文件。
- **图库与链接**：瀑布流图库，支持搜索、格式筛选、排序、详情与批量删除；可复制原图/缩略图直链、Markdown、HTML、BBCode。
- **多种登录方式**：账号密码、邮箱验证码、GitHub OAuth 与 IAM（OpenID Connect），均可在后台独立开关。
- **IAM / OIDC 登录**：后台填写 Issuer URL、Client ID 与 Client Secret 即可接入；通过 Discovery 自动发现端点，使用授权码 + PKCE（S256），并校验 RS256 ID Token 与 UserInfo。支持账号绑定与开放注册时自动建号。
- **云对象存储**：支持阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云与 S3 兼容存储（AWS S3、Cloudflare R2、MinIO、Backblaze B2 等），使用原生 HTTP 签名直传，不依赖厂商 SDK；每张图片记录自己的存储位置，切换后端不影响旧图片。
- **账户与头像**：账户中心可修改头像、邮箱、密码并管理 GitHub / IAM 绑定；头像自动居中裁剪为 256×256，优先输出 WebP。
- **后台外观**：四套后台专属主题（印样白、夜航蓝、松石绿、暮光紫）；侧栏支持圆角悬浮（默认）与直角贴边，并可单独选择 8 套侧栏配色或跟随主题。
- **运维能力**：完整备份/恢复、后台自动更新、更新前自动备份与失败自动回滚；更新源支持双源自动选择、仅 GitHub 或仅自建镜像。
- **零外部依赖**：CSS、JS、图标与字体全部本地分发，不依赖外部 CDN；无构建步骤。
- **API**：管理员可创建 Bearer Token，通过 `POST /api/v1/upload` 脚本上传图片。

## 技术栈

| 类别 | 选型 |
|---|---|
| 语言 | PHP 8.2+（`declare(strict_types=1)`，原生 MVC / 路由 / 服务端渲染） |
| 数据库 | SQLite（PDO，WAL 模式、外键、`PRAGMA user_version` 自动迁移） |
| 图像处理 | GD（JPEG / PNG / GIF，WebP 可选） |
| 前端 | 原生 HTML / CSS / JavaScript，无构建步骤、无外部 CDN |
| 依赖管理 | 无 Composer / npm 依赖 |
| 运行方式 | PHP-FPM / Apache mod_php / PHP 内置开发服务器 |

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | 8.2 或更高（推荐 8.3 / 8.4） |
| 必需扩展 | `pdo_sqlite`、`gd`（含 JPEG / PNG / GIF 支持）、`fileinfo`、`mbstring` |
| 可选扩展 | WebP 支持；`zip`（备份、恢复与自动更新）；`curl`（GitHub / IAM 登录与云存储）；`openssl`（IAM 登录校验 ID Token） |
| 数据库 | SQLite，无需单独安装 |
| Web 服务器 | Nginx、Apache 或支持 PHP 的虚拟主机 |
| 可选外部服务 | SMTP（邮箱验证码登录）、GitHub、自建 IAM / OIDC 身份中心、自建 cc-origir 更新镜像、云对象存储 |

支持上传的格式：**JPG、PNG、WebP、GIF**。不支持 SVG（避免脚本注入）、HEIC 与 AVIF。

## 快速开始

1. 从 [GitHub Releases](https://github.com/yuriels/pixora/releases) 下载 `pixora-<版本>.zip`，解压到服务器目录，例如 `/var/www/pixora`。
2. **将站点根目录指向 `public/`**，不要指向项目根目录。
3. 授予 PHP 运行用户对 `config/`、`data/`、`public/uploads/` 的写权限：

   ```bash
   sudo chown -R www-data:www-data config data public/uploads
   sudo find config data public/uploads -type d -exec chmod 775 {} \;
   sudo find config data public/uploads -type f -exec chmod 664 {} \;
   ```

4. 访问 `https://你的域名/install` 完成三步安装向导；不支持 URL 重写时访问 `/index.php?r=/install`。
5. 安装完成后自动登录，安装入口随即锁定。

安装向导会生成 `config/config.php`（建议权限 `0640`）、`config/install.lock` 与 `data/pixora.sqlite`。支持 URL 重写时启用简洁链接（如 `/app/library`），否则自动回退到 `index.php?r=…` 兼容链接。

### Nginx 配置示例

```nginx
server {
    listen 80;
    server_name img.example.com;

    root /var/www/pixora/public;
    index index.php;

    client_max_body_size 64m; # 不小于 PHP 的 post_max_size

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # 上传目录只作为静态文件返回，禁止任何脚本
    location ^~ /uploads/ {
        autoindex off;
        expires 30d;
        add_header Cache-Control "public, max-age=2592000, immutable";
        add_header X-Content-Type-Options nosniff always;

        location ~* \.(php|phtml|phar|pht|cgi|pl|py|sh)$ {
            deny all;
        }
        try_files $uri =404;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock; # 按实际路径修改
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

Apache 只需将 `DocumentRoot` 指向 `public/` 并启用 `mod_rewrite`。`public/.htaccess` 提供重写规则，`public/uploads/.htaccess` 关闭脚本执行。若无法使用 `.htaccess`，安装向导会自动启用兼容链接。

**子目录部署**：将 `/img` 映射到项目的 `public/`（例如 Nginx 使用 `alias /var/www/pixora/public/;`），安装时把站点地址填写为 `https://example.com/img`。

**PHP 配置建议**：

```ini
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 60
```

单张图片上限不能超过 `upload_max_filesize` 与 `post_max_size` 中较小者；使用 Nginx 时 `client_max_body_size` 也应不小于 `post_max_size`。

## 使用指南

| 角色 | 入口 | 说明 |
|---|---|---|
| 管理员 | `/app` | 上传、图库（全部用户图片）、用户管理、设置、备份与更新 |
| 普通用户 | `/u` | 上传、我的图片、账户中心 |
| 所有用户 | `/u/account` | 账号中心：头像、邮箱、密码、GitHub 与 IAM 绑定 |

登录页与注册页会根据后台开关展示可用方式：

- **账号密码**：用户名或邮箱 + 密码。
- **邮箱验证码**：向已注册邮箱发送 6 位验证码，10 分钟内有效，最多尝试 5 次，同邮箱 60 秒内不可重复发送；不会自动注册，需要先配置 SMTP。
- **GitHub OAuth**：开放注册时首次登录自动创建普通用户账号（随机占位密码，需设置密码后才能解除绑定）；未开放时仅允许已绑定账号登录。
- **IAM（OIDC）**：同样支持自动建号与账号绑定；账号按 IAM 服务地址与 `sub` 识别，仅当邮箱已验证时写入登录邮箱。

### 后台设置

后台 `设置` 包含：站点、后台外观、上传规则、云存储、用户与访问、登录方式、版本更新、备份、管理员密码与 API 令牌。

- **后台外观**：主题、侧栏样式与侧栏配色仅作用于管理台，保存后立即生效。
- **登录方式**：分别开关账号密码、邮箱验证码、GitHub 与 IAM，至少保留一种；关闭密码登录前会校验当前管理员是否已有其他可用登录方式。
  - **GitHub OAuth App**：在 GitHub 新建 OAuth App，把设置页显示的 `Authorization callback URL` 原样填入，再填写 Client ID 与 Client Secret。需要 `curl`。
  - **IAM / OIDC 应用**：在统一身份中心（如自建 Origir IAM）新建应用，把设置页显示的 `IAM 回调地址` 原样填入回调地址列表，并授予 `openid`、`profile`、`email`。推荐使用机密客户端并填写 Client Secret；公共客户端可留空，登录时自动使用 PKCE。服务地址填写身份中心站点根地址，Pixora 会读取 `/.well-known/openid-configuration`。生产环境需 HTTPS，本机调试可使用 `127.0.0.1` 或 `localhost`。需要 `curl` 与 `openssl`。更换服务地址后原有 IAM 绑定不会自动迁移。
  - 使用兼容链接时，回调地址会带 `index.php?r=...`，请完整复制设置页显示的地址。
- **用户与访问**：可独立控制新用户注册与普通用户上传；管理员不受上传开关限制。
- **用户管理**：`/app/users` 展示来源（管理员/账号密码/GitHub/IAM）、状态、图片数、占用与最近登录时间，支持停用/恢复与删除普通用户。

### 云存储

默认使用本地存储。管理员进入 **设置 → 云存储** 选择驱动、填写凭据并点击 **测试连接**（上传并删除一个极小测试对象）：

| 驱动 | 必填配置 | 说明 |
|---|---|---|
| 阿里云 OSS | AccessKey ID、AccessKey Secret、Bucket、Endpoint | Endpoint 为地域节点；可填 CDN/自定义访问域名 |
| 腾讯云 COS | SecretId、SecretKey、Bucket、Region | Bucket 格式为 `名称-APPID`；Endpoint 可选 |
| 七牛云 Kodo | AccessKey、SecretKey、Bucket、访问域名 | 访问域名需可公开读取 |
| 又拍云 | 操作员、操作员密码、服务名称 | 推荐填写已绑定的加速/自定义域名 |
| S3 兼容存储 | Access Key、Secret Key、Bucket、Endpoint | 支持 AWS S3、Cloudflare R2、MinIO、Backblaze B2 等 |

- Bucket 需允许公共读取（或通过自定义域名/CDN 提供公开访问），否则图片直链无法打开。
- 建议使用最小权限凭据；凭据保存在 `data/pixora.sqlite`，请保护数据库与备份。
- 新上传先暂存本机，云端上传成功后清理；失败会回滚已上传对象。切换存储只影响之后上传的图片，旧图片继续从原存储位置加载与删除。
- 头像仍保存在本地 `public/uploads/avatars/`；云端原图与缩略图不包含在站内备份 ZIP 中，请在云服务商侧另行备份。

## 升级

### 后台自动更新（推荐）

1. 确认 PHP 已启用 `zip` 扩展，且运行用户对 `app/`、`dev/`、`public/`、`data/` 可写。
2. 登录后台，进入 **设置 → 版本更新 → 检查更新**，点击 **更新到 v…**。

更新只覆盖 `app/`、`dev/`、`public/`（排除 `public/uploads/`）、`README.md` 与 `.gitignore`，不会修改 `config/`、`config/install.lock`、`data/` 与 `public/uploads/`。更新前自动创建完整备份，写入失败自动回滚；下载包会校验大小、版本号、结构及可用时的 SHA-256。

### 手动覆盖升级

先备份并下载站外保存，再用新版覆盖 `app/`、`dev/`、`public/` 与 `README.md`，保留 `config/`、`data/`、`public/uploads/`。首次访问时数据库会自动迁移。

- 从 1.0.x / 1.2.x 升级：自动补齐用户字段与 `email_codes` 表。
- 从 1.3.x 升级到 1.4.0+：自动新增 `images.storage_driver`。
- 从 1.4.x 升级到 1.5.0+：新增后台主题与侧栏样式，无需迁移。
- 从 1.5.0 升级到 1.5.1+：新增四种更新源模式与独立侧栏配色，无需迁移。
- 从 1.5.x 升级到 1.6.0+：自动补齐 `users.iam_id`、`iam_issuer`、`iam_login` 字段及唯一索引；新增 IAM 登录配置，不配置时不影响现有登录方式。

### 更新源说明

在 **设置 → 版本更新 → 更新源设置** 选择模式：

- **自动（优先镜像）**：同时检测 GitHub 与自建镜像，版本不同取较高者，同版本优先镜像。
- **自动（优先 GitHub）**：同时检测双源，同版本优先 GitHub。
- **仅 GitHub Releases**：只查询 GitHub。
- **仅国内镜像**：只查询填写的镜像地址，适合无法稳定访问 GitHub 的服务器。

国内镜像需自行部署 cc-origir 服务并填写**你自己的镜像地址**，不预置任何第三方公共镜像；选择“仅国内镜像”时必须填写地址。任一源失败不影响另一源；下载地址仅允许 GitHub 官方更新域名与当前启用的镜像域名，生产环境强制 HTTPS。检查更新需要访问 `api.github.com`，下载需要访问 GitHub 资源域名，未登录 API 约每小时 60 次/IP，结果会缓存。

## API

在 **设置 → API 令牌** 创建令牌后，通过 Bearer Token 上传图片。令牌只能上传，不能列出或删除图片；明文仅在创建时显示一次，数据库只保存 SHA-256 哈希。

`POST /api/v1/upload`

```bash
curl -X POST "https://img.example.com/api/v1/upload" \
  -H "Authorization: Bearer pxr_你的令牌" \
  -H "Accept: application/json" \
  -F "file=@photo.jpg"
```

兼容链接模式下使用 `https://img.example.com/index.php?r=%2Fapi%2Fv1%2Fupload`。

成功返回 `201`，`data` 包含 `id`、`url`、`thumb_url`、`original_name`、`mime`、`ext`、`width`、`height`、`size`、`is_animated`、`source`、`created_at` 以及 `links`（`url`、`thumb_url`、`markdown`、`html`、`bbcode`、`thumb_markdown`）。错误统一返回 `{ "ok": false, "error": "说明" }`。

| 状态码 | 含义 |
|---|---|
| `201` | 上传成功 |
| `401` | 未登录，或令牌无效、已吊销、所属账号已停用 |
| `403` | 普通用户上传功能已关闭 |
| `419` | 网页会话 CSRF 校验失败 |
| `422` | 文件为空、超过限制、格式不允许、伪装文件或图片损坏 |
| `429` | 频率超限：每个令牌每小时 120 张，网页会话每小时 300 张 |

其他接口：

| 方法与路径 | 说明 |
|---|---|
| `POST /api/v1/upload` | 上传图片（Bearer Token 或已登录网页会话） |
| `GET /api/v1/stats` | 当前账号可访问图片的数量与占用 |
| `GET /api/v1/images` | 图片列表（管理员可见全部，普通用户仅自己的图片） |
| `DELETE /api/v1/images/{id}` | 删除单张图片 |
| `POST /api/v1/images/batch-delete` | 批量删除图片 |
| `POST /api/v1/auth/email-code` | 发送邮箱登录验证码（登录页使用） |

> 图片列表、删除与批量删除接口使用网页登录会话并校验 CSRF Token；API 令牌仅用于上传。

## 备份与恢复

管理员进入 **设置 → 备份** 可创建、下载、删除与恢复完整 ZIP 备份：

- 备份位于 `data/backups/`（`public/` 之外，不可通过网址直接访问），包含程序代码、`config/config.php`、`config/install.lock`、数据库一致性快照与本地 `public/uploads/` 图片及头像。
- 恢复前自动创建“恢复前自动备份”；恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态。
- 更新前与恢复前会自动生成备份；备份 ZIP 包含 SMTP、GitHub / IAM 与云存储凭据，请妥善保管。云端对象存储中的图片不包含在 ZIP 内。

应急备份与重置安装（操作前请先备份）：

```bash
# 命令行应急备份示例（优先使用后台一致性快照备份）
tar -czf pixora-backup-$(date +%F).tgz config/config.php data/pixora.sqlite* public/uploads

# 重置安装：会清空全部图片与管理员信息
rm -f config/config.php config/install.lock data/pixora.sqlite data/pixora.sqlite-wal data/pixora.sqlite-shm
rm -rf data/backups data/tmp data/update-check.json public/uploads/i/* public/uploads/avatars
```

然后重新访问 `/install`。

## 配置与数据

`config/config.php` 由安装向导生成（不在版本库中，建议权限 `0640`）：

| 配置项 | 说明 |
|---|---|
| `app_key` | 应用密钥；泄露后请立即更换并重新登录 |
| `debug` | 调试模式，生产环境保持 `false` |
| `timezone` | 站点时区，默认 `Asia/Shanghai` |
| `base_path` | 子目录部署时的路径前缀，根目录留空 |
| `pretty_urls` | 是否使用简洁链接；`false` 时使用 `index.php?r=…` |
| `db_path` / `upload_dir` | 数据库与上传目录，默认 `data/pixora.sqlite` / `public/uploads` |
| `update_api_url` / `update_releases_page` / `update_extra_hosts` | 更新源与下载域名配置 |

| 运行时路径 | 说明 |
|---|---|
| `data/pixora.sqlite` | 图片索引、用户与设置（含 SMTP 密码、GitHub / IAM Client Secret、云存储凭据） |
| `public/uploads/i/` | 本地图片与缩略图；云存储模式下不落盘保留 |
| `public/uploads/avatars/` | 用户头像 |
| `data/backups/` | 后台备份 ZIP |
| `data/tmp/` | 更新下载、解压、锁文件与云端上传暂存 |
| `data/logs/app.log` | 应用日志 |
| `data/update-check.json` | 更新检查缓存 |

> `config/config.php`、`data/pixora.sqlite` 与备份 ZIP 包含站点密钥与第三方凭据，请勿提交到版本库或公开分享。

## 安全说明

- **站点根目录**：务必只暴露 `public/`，切勿将项目根目录设为站点根目录。
- **上传防护**：仅接受 JPG / PNG / WebP / GIF，双重校验真实类型并重新编码；上传目录禁止脚本执行。
- **传输与账户**：生产环境启用 HTTPS；密码使用 `password_hash()`，登录成功后重建会话，修改操作校验 CSRF，登录/注册/验证码/上传均有频率限制。
- **密钥保护**：保护 `config/config.php`、数据库与备份文件，使用仅限单个 Bucket 的最小权限云存储凭据。
- **更新安全**：仅允许官方更新域名与当前启用的镜像域名，校验压缩包与 SHA-256，更新前自动备份并在失败时回滚。
- **漏洞报告**：请通过仓库 Security Advisories 私密报告，修复发布前请勿公开披露细节。

## 常见问题

**宝塔提示 `open_basedir restriction in effect`？**

站点根目录指向 `public/` 后，宝塔“防跨站攻击”默认只允许访问站点目录。请关闭该功能，或将其允许路径改为整个项目目录（推荐），例如 `.user.ini` 中写入 `open_basedir=/www/wwwroot/pixora/:/tmp/`。同时确认 `config/`、`data/`、`public/uploads/` 对运行用户可写；**不要把网站根目录改回项目根目录**。

**访问 `/install` 404 / 403？**

确认站点根目录指向 `public/` 且 PHP 正常解析 `index.php`；不支持重写时访问 `/index.php?r=/install`。

**上传提示超过服务器限制？**

调大 `upload_max_filesize`、`post_max_size` 与 Nginx 的 `client_max_body_size`，后台设置的上限也不能超过 PHP 限制。

**图片打不开或链接域名不对？**

到 **设置 → 站点信息** 检查站点地址的协议、域名与子目录（末尾不带斜杠）。已复制出去的旧链接不会自动改写。

**需关闭自动更新或修改配置文件时？**

手动编辑 `config/config.php`；更新不会覆盖该文件。简洁链接失效时可将 `pretty_urls` 改为 `false`，或补齐 Web 服务器重写规则。

**邮箱验证码收不到？**

先在 **设置 → 登录方式** 保存 SMTP 配置并发送测试邮件；注意端口与加密方式配对（465 + SSL 或 587 + STARTTLS），很多邮箱需填写授权码。

**GitHub / IAM 登录失败？**

确认设置页显示的回调地址与 OAuth / OIDC 应用中登记的值完全一致（含协议、域名、端口、路径与查询参数），PHP 已启用 `curl` 与 `openssl`，站点地址与浏览器实际访问地址一致。IAM 还需确认服务地址可访问 `/.well-known/openid-configuration`，且授权范围包含 `openid profile email`。若使用自建 Origir IAM 1.4.1 或更早版本，请更新包含授权确认页 CSP 修复的版本，否则首次同意授权后可能无法跳回子站。

**关闭密码登录后被锁住？**

设置页会阻止管理员在未配置邮箱、GitHub 或 IAM 时关闭密码登录。若因手动修改数据库仍被锁住，执行：

```bash
sqlite3 data/pixora.sqlite "UPDATE settings SET value='1' WHERE key='allow_password_login';"
```

**检查更新失败？**

确认服务器可访问 `api.github.com` 及你填写的镜像地址。GitHub 未登录 API 有速率限制，Pixora 会缓存结果；失败不影响上传、图库等功能。

**云存储上传失败或旧图片链接会变吗？**

先确认 `curl` 已启用，检查 Endpoint、Bucket、地域、访问域名与密钥权限。切换存储不会改变旧图片链接；站内备份不包含云端图片，请在云服务商侧另行备份。

**更新按钮灰色或提示文件不可写？**

自动更新需要 `zip` 扩展，且运行用户对 `app/`、`dev/`、`public/`、`data/` 与根目录的 `README.md`、`.gitignore` 可写。宝塔通常为 `www` 用户，可执行：

```bash
chown -R www:www /www/wwwroot/pixora/app /www/wwwroot/pixora/dev /www/wwwroot/pixora/public /www/wwwroot/pixora/data
```

**更新失败会丢图片吗？**

不会修改 `config/`、`data/` 与 `public/uploads/`；失败会自动回滚，也可在 **设置 → 备份** 手动恢复。

**忘记管理员密码？**

当前版本没有自助找回。请先备份数据库，再用 `password_hash()` 生成新哈希并更新 `users.password_hash`，或清空 `users` 表与安装文件后重装（会丢失用户与图片索引）。

## 本地开发

```bash
php -S 127.0.0.1:8130 -t public dev/router.php
# 需要测试较大文件时：
php -d upload_max_filesize=64M -d post_max_size=64M -S 127.0.0.1:8130 -t public dev/router.php
```

访问 `http://127.0.0.1:8130/install` 完成安装。生成测试图片（输出目录可自定义，不要提交到版本库）：

```bash
php dev/make-samples.php /tmp/pixora-samples
```

### 发布新版本（维护者）

1. 更新 `app/bootstrap.php` 中的 `PIXORA_VERSION`，提交并创建与版本号一致的标签（如 `v1.6.0`）。
2. 运行 `php dev/package.php` 生成发布包（默认输出 `pixora-<版本>.zip`，也可传入输出路径），作为正式 Release 附件上传（不要勾选 Pre-release）。发布包顶层目录为 `pixora/`，不包含 `config/config.php`、数据库、备份与用户上传图片；包内版本号必须与 Release 标签一致。
3. Release 未上传 ZIP 附件时，Pixora 会回退到源提供的源码 zipball。如使用自建更新镜像，请同步发布包并手动启用。

## 目录结构

```text
pixora/
├─ public/                 # 站点根目录：唯一入口、静态资源、上传目录
│  ├─ index.php
│  ├─ assets/              # 本地 CSS / JS / 图标 / 字体
│  └─ uploads/             # 图片、缩略图与头像（禁止脚本执行）
├─ app/
│  ├─ Controllers/         # 安装、认证、OAuth / IAM、上传、图库、设置、维护
│  ├─ views/               # 服务端渲染模板
│  ├─ Storage/             # 本地 / OSS / COS / 七牛 / 又拍云 / S3 驱动
│  ├─ Application.php      # 路由与请求分发
│  ├─ ImageProcessor.php   # 校验、方向校正、重编码、缩略图
│  ├─ StorageService.php   # 存储驱动与云端写入
│  ├─ Iam.php / GitHub.php # OIDC 与 GitHub OAuth 客户端
│  ├─ UpdateService.php    # 更新源检测、校验与自动更新
│  ├─ BackupService.php    # 备份、恢复与更新前自动备份
│  ├─ Schema.php           # 建表与旧库迁移
│  └─ ...
├─ config/                 # 安装向导生成的配置与安装锁（不纳入版本库）
├─ data/                   # SQLite、日志、临时目录、备份与更新缓存（不纳入版本库）
├─ dev/                    # 本地路由、打包与开发辅助脚本
└─ README.md
```

## 版本边界

- 单管理员 + 多普通用户；不支持多管理员分级权限或普通用户提权。
- 注册不发送邮箱验证邮件，不支持自助找回密码。
- 不支持按用户设置存储配额；图片处理使用全局上传规则。
- 暂不支持 CDN 自动刷新、公开相册、标签、图片过期、分享密码与水印；对象存储生命周期、跨区域复制与版本控制请在云服务商控制台配置。
- 不提供历史本地图片批量迁移到云端的后台工具。
- 自动更新仅支持正式版本，不支持预发布通道、任意历史版本回滚或定时自动安装。
- 备份为整站本地文件与数据库的完整 ZIP，不支持增量备份、远程上传或打包云端对象；每张图片仅生成一个缩略图。
- SQLite 适合个人与小团队流量；图片量很大或多人高并发写入时建议自行评估迁移方案。

## 参与贡献

欢迎通过 Issue 反馈问题、提出建议或提交 Pull Request：

1. 先搜索已有 Issue；反馈时请说明 PHP 版本、Web 服务器、部署方式、复现步骤与报错信息。
2. 提交前请在本地完成安装、升级、上传、图库与 API 的回归验证。
3. 遵循现有风格：PHP 8.2+、`declare(strict_types=1)`、原生依赖、无构建步骤，不引入不必要的外部依赖。
4. 不要提交 `config/config.php`、`config/install.lock`、`data/` 下的数据库/日志/备份、`public/uploads/` 下的用户文件或任何密钥。
5. 涉及界面变更时请检查桌面端与移动端的深浅色主题；涉及更新功能时请勿写入任何私有或公共镜像地址。

## 许可证与第三方资源

- 本仓库目前尚未包含 `LICENSE` 文件。在仓库所有者补充开源许可证之前，内容默认保留所有权利；如计划接受外部贡献与再分发，建议先添加合适的许可证文件（例如 MIT 或 Apache-2.0）。
- 登录/注册页使用的 SmileySans、Space Grotesk 与 JetBrains Mono 字体位于 `public/assets/fonts/`，均按 SIL Open Font License 1.1 授权，随项目本地分发，不依赖外部 CDN。
