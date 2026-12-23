# Pixora

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#环境要求)
[![SQLite](https://img.shields.io/badge/Database-SQLite-003B57?logo=sqlite&logoColor=white)](#技术栈)
[![No Build Step](https://img.shields.io/badge/build-none-2ea44f)](#技术栈)
[![Release](https://img.shields.io/github/v/release/yuriels/pixora?display_name=tag)](https://github.com/yuriels/pixora/releases)

Pixora 是一个轻量、零依赖的自托管多用户图床。它使用原生 PHP 8.2+ 与 SQLite，不需要 Composer、Node.js、Redis 或 Docker；上传项目、跑一遍网页安装向导即可运行。默认使用本地存储，图片由 Web 服务器直接作为静态文件返回；也可在后台切换到阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云或 S3 兼容对象存储。配置、数据库和备份都放在站点根目录之外。

## 目录

- [项目简介](#项目简介)
- [功能特性](#功能特性)
- [技术栈](#技术栈)
- [环境要求](#环境要求)
- [快速开始](#快速开始)
  - [生产环境安装](#生产环境安装)
  - [Web 服务器配置](#web-服务器配置)
  - [部署在子目录](#部署在子目录)
  - [PHP 配置建议](#php-配置建议)
- [升级](#升级)
- [使用指南](#使用指南)
  - [角色与入口](#角色与入口)
  - [注册与登录](#注册与登录)
  - [上传与图库](#上传与图库)
  - [云存储](#云存储)
  - [账户中心与头像](#账户中心与头像)
  - [后台设置](#后台设置)
  - [用户管理](#用户管理)
- [配置说明](#配置说明)
- [API](#api)
- [备份与恢复](#备份与恢复)
- [安全说明](#安全说明)
- [常见问题](#常见问题)
- [本地开发](#本地开发)
- [目录结构](#目录结构)
- [版本边界与路线图](#版本边界与路线图)
- [参与贡献](#参与贡献)
- [许可证](#许可证)
- [第三方资源](#第三方资源)

## 项目简介

Pixora 面向个人用户与小团队，提供图片托管服务：

- **单管理员 + 多普通用户**：管理员使用 `/app` 后台，普通用户使用 `/u` 工作台，图片按账号隔离。
- **零外部依赖**：不依赖 Composer、Node、Redis 或 Docker；所有前端资源（CSS、JS、图标、字体）均随项目本地分发，不依赖外部 CDN。
- **部署结构**：站点根目录只暴露 `public/`，数据库、配置和备份位于公共目录之外；上传内容经过真实类型校验，普通位图重新编码并清除元数据。
- **可选云对象存储**：支持阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云以及 S3 兼容服务（AWS S3、Cloudflare R2、MinIO 等），使用各平台原生 HTTP 签名直传，不依赖厂商 SDK；每张图片记录自己的存储位置，切换后端不影响旧图片。
- **运维功能**：后台支持备份/恢复、自动更新，更新前自动创建完整备份，失败自动回滚。
- **可选的国内更新镜像**：默认仅从 GitHub Releases 检测更新；如自行部署了 cc-origir 镜像，可在后台填写自己的镜像地址并开启双源检测，不预置任何第三方公共镜像。

最新版本与更新说明见 [GitHub Releases](https://github.com/yuriels/pixora/releases)。

## 功能特性

### 安装与部署

- 三步网页安装向导：环境自检 → 站点信息 → 管理员账号。
- 自动探测 URL 重写；不支持时自动回退到 `index.php?r=…` 兼容链接。
- 安装完成后自动写入 `config/config.php`、初始化数据库并生成 `config/install.lock` 锁定安装入口。
- 支持 Nginx、Apache 与常见 PHP 虚拟主机，可部署在域名根目录或子目录。

### 用户与权限

- 管理员后台（`/app`）：上传、图库、用户管理、系统设置、备份与恢复。
- 普通用户工作台（`/u`）：上传、我的图片、账户中心。
- 图片按账号隔离：普通用户只能查看、删除和批量删除自己的图片。
- 后台可独立开关：新用户注册、普通用户上传、账号密码登录、邮箱验证码登录、GitHub 登录、IAM（OIDC）登录。
- 用户管理：查看用户名/头像、邮箱、来源、状态、图片数、占用、注册与最近登录时间；支持停用/恢复账号、删除普通用户及其图片、缩略图与头像。

### 上传与图片处理

- 网页上传：点击选择、拖拽、`Ctrl + V` 粘贴剪贴板截图、多文件队列、进度条与失败重试。
- 支持 JPG、PNG、WebP、GIF；拒绝 SVG、HTML、PHP 等非图片文件。
- 使用 `fileinfo` 与 `getimagesize` 双重校验真实类型，不信任扩展名与请求 `Content-Type`。
- JPEG EXIF 方向自动校正；普通位图重新编码，清除 EXIF 等元数据及尾部夹带内容。
- 生成缩略图（优先 WebP，不可用时回退 JPEG）；GIF 与动态 WebP 保留原始文件以维持动画。
- 支持配置单张大小上限、缩略图最长边与允许的图片格式。

### 存储与云对象存储

- 本地存储：默认写入 `public/uploads/i/YYYY/MM/`，由 Web 服务器直接返回。
- 云对象存储：支持阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云、S3 兼容存储（AWS S3、Cloudflare R2、MinIO、Backblaze B2 等）。
- 后台 **设置 → 云存储** 选择驱动、填写凭据、可选对象键前缀，并支持“测试连接”（上传并删除一个极小的测试对象）。
- 新上传的图片与缩略图先在本机临时暂存，上传云端成功后清理暂存文件；上传失败会回滚已上传对象并清理暂存目录，不写入图片记录，也不在 `public/` 留下文件。
- 每张图片记录所属存储驱动：切换存储只影响之后上传的图片，已有图片继续从原存储位置加载与删除；删除图片时按其所属存储驱动清理对象。
- 敏感字段（SecretKey、COS SecretKey、七牛 SecretKey、又拍云密码等）不在页面回显，留空保存表示保持原值；Endpoint 与访问域名默认强制 HTTPS（本机测试地址除外）。
- 云端原图与缩略图不包含在站内本地备份 ZIP 中，请在云服务商侧另行备份或开启版本控制。

### 云存储

默认使用本地存储，无需任何配置。需要将图片托管到对象存储时，管理员进入 **设置 → 云存储**：

1. 选择存储驱动卡片（本地存储、阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云、S3 兼容存储）。
2. 填写对应凭据、Bucket、地域/Endpoint 与可选的访问域名/CDN，并可选设置对象键前缀（例如 `pixora`，写入后的键形如 `pixora/i/2026/12/xxx.png`）。
3. 保存后，点击下方 **测试连接**。测试会用已保存的配置上传一个 `pixora-connection-test/…` 测试对象并立即删除，以确认凭据、网络和 Bucket 权限。
4. 之后新上传的图片写入所选后端；已有图片保持原有存储位置与链接，切换回本地或其他驱动不会移动或改写它们。

各驱动的关键配置：

| 驱动 | 必填配置 | 说明 |
|---|---|---|
| 阿里云 OSS | AccessKey ID、AccessKey Secret、Bucket、Endpoint | Endpoint 为地域节点（如 `https://oss-cn-hangzhou.aliyuncs.com`）；可填 CDN/自定义访问域名，留空使用 `https://{bucket}.{endpoint}` |
| 腾讯云 COS | SecretId、SecretKey、Bucket、Region | Bucket 格式为 `名称-APPID`；Endpoint 可选，留空使用 `https://{bucket}.cos.{region}.myqcloud.com` |
| 七牛云 Kodo | AccessKey、SecretKey、Bucket、访问域名 | 访问域名必填且需可公开读取；上传地址默认 `https://upload.qiniup.com`，管理 API 默认 `https://rs.qiniuapi.com`，均可按实际情况覆盖 |
| 又拍云 | 操作员、操作员密码、服务名称 | 访问域名可选，留空使用测试域名 `{bucket}.test.upcdn.net`；推荐填写已绑定的加速/自定义域名 |
| S3 兼容存储 | Access Key、Secret Key、Bucket、Endpoint | 支持 AWS S3、Cloudflare R2、MinIO、Backblaze B2 等；Region 留空默认 `us-east-1`；MinIO 等通常需要开启“路径风格访问（Path-style）” |

注意事项：

- Bucket 需允许公共读取（或通过自定义域名/CDN 提供公开访问），否则图片直链无法打开；Pixora 只负责按配置拼接公开 URL。
- 建议为云存储创建最小权限凭据（例如仅限单个 Bucket 对象读写的 RAM 子账号/R2 API Token/七牛空间密钥/又拍云操作员），不要使用主账号全权限密钥。
- 使用云存储需要 PHP 启用 `curl` 扩展。Endpoint 与访问域名在生产环境必须使用 HTTPS；仅 `localhost` / `127.0.0.1` 允许 HTTP 便于本地调试。
- 用户头像仍保存在本地 `public/uploads/avatars/`，不随图片存储驱动切换。
- 凭据保存在 `data/pixora.sqlite` 的 `settings` 表中，与 SMTP 密码、GitHub Secret 一样属于敏感数据，请保护数据库与备份文件。
- 云存储图片不包含在站内备份 ZIP 中；手动备份/迁移时需在云服务商侧单独备份，并在迁移数据库后保留原云存储配置。

### 图库与链接

- 瀑布流图库，支持按文件名或上传者搜索、按格式筛选、多字段排序。
- 图片详情弹窗：查看尺寸、大小、格式、上传来源、上传者与上传时间。
- 复制原图直链、缩略图直链、Markdown、HTML、BBCode 与缩略图 Markdown。
- 支持单张删除、批量删除与“全选本页”；`/` 聚焦搜索框，`Esc` 关闭弹窗。

### 登录与账户

- 账号密码登录：支持用户名或邮箱。
- 邮箱验证码登录：通过 SMTP 发送 6 位验证码，10 分钟有效、最多尝试 5 次；同邮箱 60 秒内不可重复发送。
- GitHub OAuth 登录：开放注册时首次登录自动创建普通用户账号；未开放时仅允许已绑定账号登录。
- IAM（OpenID Connect）登录：在后台填写统一身份中心 / OIDC 服务地址（Issuer）、Client ID 与 Client Secret 即可接入；使用 Discovery 自动发现端点，授权码 + PKCE（S256），并校验 RS256 ID Token 与 UserInfo。开放注册时首次登录自动创建普通用户账号；未开放时仅允许已绑定账号登录。
- 账户中心（`/u/account`）：修改个人头像、登录邮箱、登录密码，绑定或解除 GitHub 与 IAM。
- 个人头像：支持 JPG/PNG/WebP/GIF（≤ 5 MB），服务端居中裁剪为 256×256 并输出 WebP（回退 PNG/JPEG）；全站展示并支持移除恢复首字母头像。
- 频率限制：同 IP 每小时最多注册 10 次；连续密码登录失败 5 次限制 15 分钟；验证码发送与校验独立限流。

### 更新、备份与运维

- 版本检查：默认检测 GitHub Releases 最新正式版本，结果缓存 6 小时（全部源失败时缓存 15 分钟），支持手动立即检查。
- 可选双源更新：管理员可自行部署 cc-origir 镜像，在后台填写自己的镜像地址并显式开启后，与 GitHub 同时检测；自动选择较高版本，同版本优先国内镜像，任一源不可用时另一源仍可工作。
- 更新校验：校验下载包大小、PK 头、版本号、包结构与可选 SHA-256；自动创建更新前备份；仅覆盖程序文件，写入失败自动回滚。
- 完整备份：生成包含程序代码、配置、安装锁、数据库一致性快照和本地 `public/uploads/` 图片的 ZIP；支持下载、删除与恢复，恢复前自动再备份。使用云存储后上传的图片保存在对象存储中，不包含在备份 ZIP 内。
- API 令牌：管理员可创建 Bearer Token 用于脚本上传；数据库仅保存令牌的 SHA-256 哈希。

### 界面

- 响应式布局，支持桌面与移动端。
- 深浅色主题切换。
- 后台提供印样白、夜航蓝、松石绿、暮光紫四套专属主题，可统一调整左侧栏、面板与强调色；侧栏支持圆角悬浮（默认）与直角贴边两种样式，并可单独选择靛蓝、海蓝、松石、松林、暮紫、绯红、琥珀、石墨等侧栏配色。
- 登录/注册页展示风格、后台分区设置导航与独立用户工作台。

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
| 可选扩展 | WebP 支持（缩略图与头像优先输出 WebP）；`zip`（备份、恢复与自动更新需要）；`curl`（GitHub / IAM 登录与云存储必须启用；未启用时自动更新回退到 `allow_url_fopen`）；`openssl`（IAM 登录校验 ID Token 签名需要） |
| 数据库 | 无需单独安装，使用 SQLite |
| Web 服务器 | Nginx、Apache 或支持 PHP 的虚拟主机 |
| 可选外部服务 | SMTP 服务（邮箱验证码登录）；GitHub 网络（版本检查、自动更新与 GitHub 登录）；自建 IAM / OpenID Connect 身份中心（IAM 登录）；可选的自建 cc-origir 更新镜像（需自行部署）；可选云对象存储服务（阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云或 S3 兼容服务及可选 CDN） |

支持上传的格式：**JPG、PNG、WebP、GIF**。不支持 SVG（避免脚本注入）、HEIC 与 AVIF。

## 快速开始

### 生产环境安装

1. 从 [GitHub Releases](https://github.com/yuriels/pixora/releases) 下载最新发布包 `pixora-<版本>.zip`，解压到服务器目录，例如 `/var/www/pixora`。
2. **把站点根目录指向 `public/`**，不要指向项目根目录。
3. 给 PHP 运行用户授予以下目录的写权限：`config/`、`data/`、`public/uploads/`。
4. 浏览器访问 `https://你的域名/install`，按向导完成安装。
   - 若服务器不支持 URL 重写，可访问 `https://你的域名/index.php?r=/install`。
5. 安装完成后会自动登录进入工作台，安装入口随即锁定。

向导第 2 步会探测 URL 重写：支持时启用简洁链接（如 `/app/library`）；不支持时自动改用兼容链接（如 `/index.php?r=%2Fapp%2Flibrary`），功能不受影响。

以 Debian / Ubuntu 的 `www-data` 为例设置目录权限：

```bash
sudo chown -R www-data:www-data config data public/uploads
sudo find config data public/uploads -type d -exec chmod 775 {} \;
sudo find config data public/uploads -type f -exec chmod 664 {} \;
```

安装向导会生成 `config/config.php`（建议权限 `0640`）、`config/install.lock` 与 `data/pixora.sqlite`。

### Web 服务器配置

#### Nginx（推荐）

```nginx
server {
    listen 80;
    server_name img.example.com;

    root /var/www/pixora/public;
    index index.php;

    # 不小于 PHP 的 post_max_size
    client_max_body_size 64m;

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
        fastcgi_pass unix:/run/php/php8.3-fpm.sock; # 按实际 PHP-FPM 地址修改
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

配置 HTTPS 时监听 443 并加载证书即可。`config/`、`data/`、`app/` 均不在 `root` 下，不会被 Web 服务器直接访问。

#### Apache

- 将 `DocumentRoot` 指向 `public/`。
- 启用 `mod_rewrite`，并允许 `.htaccess`（`AllowOverride All`，或至少允许 `FileInfo`、`Indexes`、`AuthConfig`、`Limit`）。
- `public/.htaccess` 提供简洁链接重写；`public/uploads/.htaccess` 关闭脚本处理并拒绝脚本文件访问。
- 若无法使用 `.htaccess`，安装向导会自动启用兼容链接，页面与 API 仍可正常使用。

### 部署在子目录

可以将 Pixora 部署在 `https://example.com/img` 这类子目录下：把 `/img` 映射到项目的 `public/` 目录（例如 Nginx 使用 `alias /var/www/pixora/public/;`），然后在安装向导中把“站点地址”填写为 `https://example.com/img`。

### PHP 配置建议

在 `php.ini` 或主机面板中调整：

```ini
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 60
```

- 单张图片上限不能超过 `upload_max_filesize` 与 `post_max_size` 中较小者；安装向导与设置页会按当前 PHP 限制校验。
- `post_max_size` 建议略大于 `upload_max_filesize`。
- 使用 Nginx 时，`client_max_body_size` 也应不小于 `post_max_size`。

## 升级

### 方式一：后台自动更新（推荐）

1. 先确认服务器已启用 PHP `zip` 扩展，且 PHP 运行用户对 `app/`、`dev/`、`public/`、`data/` 有写权限。
2. 登录后台，进入 **设置 → 版本更新**。
3. 点击 **检查更新**，发现新版本后点击 **更新到 v…**。

更新流程：

1. 下载更新包到 `data/tmp/`。
2. 校验压缩包安全、大小、PK 头、版本号与包结构，并在发布信息提供 SHA-256 时校验下载文件的 SHA-256。
3. 自动创建“更新前自动备份”。
4. 仅覆盖 `app/`、`dev/`、`public/`（排除 `public/uploads/`）以及 `README.md`、`.gitignore`。
5. 清理更新缓存与 OPcache；若覆盖阶段写入失败，立即从更新前备份自动回滚。

更新**不会修改** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/` 中的任何内容。

### 方式二：手动覆盖升级

1. 在 **设置 → 备份** 点击“立即备份”并下载一份到服务器之外（或手动备份 `config/config.php`、`data/`、`public/uploads/`）。
2. 下载新版本发布包，解压并覆盖旧版本的 `app/`、`dev/`、`public/`、`README.md`。
3. **保留** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/`。
4. 首次访问站点时数据库会自动迁移，无需手工执行 SQL。

数据库迁移说明：

- 从 1.0.x 升级：自动补齐用户邮箱、角色、状态、GitHub 字段、`email_codes` 表，并将旧图片与旧令牌归属到管理员。
- 从 1.2.x 升级：自动新增 `users.avatar` 字段，用户头像保存在 `public/uploads/avatars/`。
- 从 1.3.0 升级到 1.3.1+：清理 1.3.0 安装时写入的出厂默认公共镜像配置，国内镜像恢复为默认关闭；管理员自行填写的其他镜像地址会保留。
- 从 1.3.x 升级到 1.4.0+：为 `images` 表新增 `storage_driver` 字段（默认 `local`），旧图片继续使用本地存储与原链接；云存储为可选功能，不配置时行为与之前一致。
- 从 1.4.x 升级到 1.5.0+：新增后台主题设置（默认「印样白」），无需数据库迁移；后台管理界面统一使用设置中选择的主题。
- 从 1.5.0 升级到 1.5.1+：更新源设置新增“自动（优先镜像）”“自动（优先 GitHub）”“仅 GitHub Releases”“仅国内镜像”四种模式；后台外观新增独立的左侧栏配色选择。无需数据库迁移，旧配置会按原有开关状态自动兼容。
- 从 1.5.x 升级到 1.6.0+：自动为 `users` 表补齐 `iam_id`、`iam_issuer`、`iam_login` 字段及 `(iam_issuer, iam_id)` 唯一索引；后台「设置 → 登录方式」新增 IAM 统一身份登录（OIDC）配置。未配置时不改变现有登录方式。
- 升级前建议始终保留一份可用的完整备份；不要删除 `data/pixora.sqlite`，否则会丢失图片索引与用户数据。

### 更新源说明

- 进入 **设置 → 版本更新 → 更新源设置** 选择检测模式：
  - **自动（优先镜像）**：同时检测 GitHub 与国内镜像；版本不同取较高者，版本相同时优先国内镜像。
  - **自动（优先 GitHub）**：同时检测 GitHub 与国内镜像；版本不同取较高者，版本相同时优先 GitHub。
  - **仅 GitHub Releases**：只查询 GitHub。
  - **仅国内镜像**：只查询你填写的镜像地址，适合无法稳定访问 GitHub 的服务器。
- 国内镜像需先自行部署 cc-origir 服务并填写**你自己部署的镜像地址**；选择“仅国内镜像”时必须填写地址，未填写地址时自动模式只会检测 GitHub。不会访问任何预设的第三方镜像。
- 任一源失败不影响另一个源；页面会展示各源状态与最终选用来源。
- 下载地址仅允许 GitHub 官方更新域名及当前配置并启用的镜像域名，每一跳重定向都会重新校验；生产环境强制 HTTPS。
- **镜像说明**：镜像被视为可信更新源。请只填写你自行部署并确认可信的地址；使用不可信的公共镜像可能带来服务不可用或版本被篡改的风险。

网络要求：

- 检查版本需要访问 `api.github.com`；下载更新包需要访问 `github.com`、`codeload.github.com`、`objects.githubusercontent.com`、`release-assets.githubusercontent.com`。
- 启用国内镜像时还需要能访问你填写的镜像地址。
- GitHub 未登录 API 有速率限制（约每小时 60 次/IP），Pixora 会缓存检测结果；检查失败不影响上传、图库等正常功能。

## 使用指南

### 角色与入口

| 角色 | 入口 | 说明 |
|---|---|---|
| 管理员 | `/app` | 上传、图库（全部用户图片）、用户管理、设置、备份与更新 |
| 普通用户 | `/u` | 上传、我的图片、账户中心 |
| 所有用户 | `/u/account` | 账号中心：头像、邮箱、密码、GitHub 与 IAM 绑定 |

登录后会自动按角色跳转；管理员也可以在账号中心设置邮箱、头像、GitHub 与 IAM 绑定。

### 注册与登录

登录页与注册页会根据后台开关展示可用方式：

- **账号密码**：用户名或邮箱 + 密码。关闭后登录页隐藏密码表单，普通用户注册页不再显示账号密码注册。
- **邮箱验证码**：向已注册邮箱发送 6 位验证码，10 分钟内有效，单个验证码最多尝试 5 次，同一邮箱 60 秒内不可重复发送；只允许已存在且状态正常的账号登录，不会自动注册。需先在后台完成 SMTP 配置。
- **GitHub OAuth**：站点开放注册时，首次 GitHub 登录自动创建普通用户账号（随机占位密码，需在账户中心设置密码后才能解除绑定）；未开放注册时只允许已绑定 GitHub 的账号登录。
- **IAM（OpenID Connect）**：站点开放注册时，首次 IAM 登录自动创建普通用户账号（随机占位密码，需在账户中心设置密码后才能解除绑定）；未开放注册时只允许已绑定 IAM 的账号登录。账号按 IAM 服务地址与 `sub` 识别，只有邮箱已验证时才写入登录邮箱。

### 上传与图库

- 上传页支持拖拽到上传区域、点击“选择图片”或 `Ctrl + V` 粘贴截图。
- 可同时选择多张图片，最多并行上传 2 张，其余自动排队。
- 上传完成后可复制直链、Markdown、HTML 或 BBCode；“最近上传”和存储统计会自动刷新。
- 管理员图库展示全部用户图片并标注上传者；普通用户图库仅展示自己的图片。
- 支持按格式筛选、按最新/最早/文件最大/文件名排序、搜索、查看详情与批量删除。

### 账户中心与头像

- **个人头像**：支持 JPG/PNG/WebP/GIF，单张不超过 5 MB（同时受 PHP 上传限制约束）。服务端校验真实类型后居中裁剪为 256×256 正方形，优先输出 WebP（不可用时回退 PNG/JPEG），保留透明底并清除 EXIF 等元数据。浏览器选择文件时会即时预览并先做格式/大小校验；保存新头像后自动删除旧文件，也可以移除头像恢复用户名首字母头像。
- **登录邮箱**：全站唯一，也用于邮箱验证码登录。
- **登录密码**：修改后当前会话保持登录；GitHub 或 IAM 自动创建的账号首次设置密码无需输入当前密码。
- **GitHub 绑定**：支持绑定与解除；未设置密码的 GitHub 账号不能解除绑定，避免失去登录方式。
- **IAM 绑定**：支持绑定与解除；未设置密码的 IAM 账号不能解除绑定，避免失去登录方式。

### 后台设置

设置页顶部包含分区导航：站点、后台外观、上传、云存储、用户与访问、登录方式、版本更新、备份、管理员密码、API 令牌。

- **站点信息**：站点名称与站点地址。站点地址用于拼接图片直链、GitHub 与 IAM 回调地址；修改后新返回的链接立即生效，路径必须与部署位置一致（子目录部署需带子目录，末尾不加斜杠）。
- **后台外观**：选择后台管理界面与左侧栏的主题，可选「印样白」「夜航蓝」「松石绿」「暮光紫」；侧栏样式可选「圆角悬浮」（默认）或「直角贴边」，侧栏配色可选「跟随主题」或靛蓝、海蓝、松石、松林、暮紫、绯红、琥珀、石墨。保存后立即生效。后台主题、侧栏样式与配色只影响管理台，不改变登录页、个人空间和图片页面。
- **上传规则**：单张大小上限、缩略图最长边（160–1600 px）、允许的格式。规则对管理员和普通用户一致，修改只影响之后上传的图片。
- **云存储**：选择本地或云对象存储驱动、配置凭据与对象键前缀并测试连接。详见[云存储](#云存储)。
- **用户与访问**：
  - `允许新用户注册`：控制登录/注册页是否开放注册，以及 GitHub / IAM 首次登录是否自动建号。
  - `允许普通用户上传图片`：关闭后普通用户上传页显示未开放提示，上传接口返回 403；管理员不受影响。
- **登录方式**：分别开关账号密码、邮箱验证码、GitHub 与 IAM 登录，至少保留一种。关闭账号密码登录前，当前管理员必须已设置邮箱、绑定 GitHub 或绑定 IAM 并开启对应方式，避免被锁在门外。
  - **SMTP 配置**：服务器、端口、加密方式（SSL 常用 465，STARTTLS 常用 587）、用户名、密码/授权码、发件邮箱、发件人名称。密码字段不回显，留空表示保持已保存的密码；保存后可发送测试邮件。
  - **GitHub OAuth App**：到 GitHub → Settings → Developer settings → OAuth Apps 新建应用，将设置页显示的 `Authorization callback URL` 原样填入 GitHub，再填写 Client ID 与 Client Secret（Secret 不回显，留空保持不变）。需要 PHP 启用 `curl` 扩展。
  - **IAM / OIDC 应用**：在支持 OAuth 2.0 / OpenID Connect 的统一身份中心（如自建 Origir IAM）中新建应用，将设置页显示的 `IAM 回调地址` 原样填入回调地址列表，授权范围包含 `openid`、`profile`、`email`；推荐使用机密客户端并填写 Client Secret（公共客户端可留空，登录时自动使用 PKCE）。服务地址填写身份中心站点根地址，Pixora 会读取 `/.well-known/openid-configuration` 获取授权、令牌、UserInfo 与 JWKS 端点；生产环境必须使用 HTTPS，本机调试可使用 `127.0.0.1` 或 `localhost`。需要 PHP 启用 `curl` 与 `openssl` 扩展。更换服务地址后，原有 IAM 绑定不会自动迁移。
  - 若使用兼容链接（`pretty_urls = false`），回调地址会带 `index.php?r=...` 查询参数，请完整复制设置页显示的地址。
- **版本更新**：查看当前版本、最新版本、更新源状态、更新说明与 SHA-256 摘要；支持检查更新、一键更新，并可在“更新源设置”中选择自动双源、仅 GitHub 或仅国内镜像。详见[升级](#升级)。
- **备份与恢复**：创建、下载、删除与恢复完整 ZIP 备份。详见[备份与恢复](#备份与恢复)。
- **管理员密码**：修改当前管理员登录密码（至少 10 位），并可从侧栏进入账号中心设置邮箱、GitHub 与 IAM 绑定。
- **API 令牌**：创建时明文仅显示一次，数据库只保存 SHA-256 哈希；吊销后立即失效；令牌只能上传，不能列出或删除图片；令牌上传的图片归属创建它的管理员。

### 用户管理

后台 `/app/users` 展示所有账号的用户名与头像、邮箱、来源（管理员/账号密码/GitHub/IAM）、状态、图片数、占用、注册时间与最近登录时间。

- 可停用/恢复普通用户：停用后无法登录，已登录会话立即失效，但已有图片直链仍然有效。
- 可删除普通用户：同时永久删除该用户的全部图片、缩略图、头像文件与索引，操作不可恢复。
- 管理员账号与当前登录账号受保护，不能在此停用或删除。

## 配置说明

### `config/config.php`

安装向导自动生成该文件（不在版本库中，建议权限 `0640`）：

| 配置项 | 说明 |
|---|---|
| `app_key` | 应用密钥，用于签名与加密敏感数据；泄露后请立即更换并重新登录 |
| `debug` | 调试模式开关；生产环境应保持 `false` |
| `timezone` | 站点时区，默认 `Asia/Shanghai` |
| `base_path` | 子目录部署时的路径前缀，根目录部署留空 |
| `pretty_urls` | 是否启用简洁链接（`/app/library`）；`false` 时使用 `index.php?r=…` |
| `db_path` | SQLite 数据库路径，默认 `data/pixora.sqlite` |
| `upload_dir` | 上传目录，默认 `public/uploads` |
| `update_api_url` | 主更新源 API 地址，默认 GitHub Releases API |
| `update_releases_page` | “查看 Release”链接地址 |
| `update_extra_hosts` | 额外允许的更新下载域名（主要用于本地开发或私有环境调试） |

### 运行时数据

| 路径 | 说明 |
|---|---|
| `data/pixora.sqlite` | 图片索引、用户账号、站点设置（含 SMTP 密码、GitHub / IAM Client Secret 与云存储凭据） |
| `public/uploads/i/` | 本地存储模式下的原图与缩略图（云存储模式下不落盘保留） |
| `public/uploads/avatars/` | 用户头像（首次上传时自动创建） |
| `data/backups/` | 后台备份 ZIP（位于 `public/` 之外，不可通过网页直接访问） |
| `data/tmp/` | 更新下载、解压、锁文件与云存储上传暂存目录 |
| `data/logs/app.log` | 应用日志（更新、备份等操作记录） |
| `data/update-check.json` | 更新检查缓存 |

> `config/config.php`、`data/pixora.sqlite` 与备份 ZIP 包含站点密钥与第三方服务凭据，请勿提交到版本库或公开分享。

## API

在 **设置 → API 令牌** 创建令牌，然后通过 Bearer Token 上传图片。令牌只能上传，不能列出或删除图片；令牌上传的图片归属创建它的管理员。

### 上传图片

`POST /api/v1/upload`

```bash
curl -X POST "https://img.example.com/api/v1/upload" \
  -H "Authorization: Bearer pxr_你的令牌" \
  -H "Accept: application/json" \
  -F "file=@photo.jpg"
```

兼容链接模式下把地址换成 `https://img.example.com/index.php?r=%2Fapi%2Fv1%2Fupload`。

成功返回 `201`：

```json
{
  "ok": true,
  "data": {
    "id": 12,
    "url": "https://img.example.com/uploads/i/2026/12/86f18fea74015a2ee059.jpg",
    "thumb_url": "https://img.example.com/uploads/i/2026/12/86f18fea74015a2ee059_thumb.webp",
    "original_name": "photo.jpg",
    "mime": "image/jpeg",
    "ext": "jpg",
    "width": 1280,
    "height": 860,
    "size": 39177,
    "is_animated": false,
    "source": "api",
    "created_at": "2026-12-21 21:45:15",
    "links": {
      "url": "https://...",
      "thumb_url": "https://...",
      "markdown": "![photo.jpg](https://...)",
      "html": "<img src=\"https://...\" alt=\"photo.jpg\">",
      "bbcode": "[img]https://...[/img]",
      "thumb_markdown": "[![photo.jpg](https://...)](https://...)"
    }
  }
}
```

返回中的 `url` / `thumb_url` 会按图片实际存储位置生成：本地存储返回站点 `/uploads/…` 地址，云存储返回配置的访问域名/CDN 地址；已有图片继续返回其原存储后端链接。

错误统一返回 `{ "ok": false, "error": "说明" }`。

| 状态码 | 含义 |
|---|---|
| `201` | 上传成功 |
| `401` | 未登录，或 API 令牌无效、已吊销、所属账号已停用 |
| `403` | 普通用户上传功能已被管理员关闭 |
| `419` | 网页会话 CSRF 校验失败，刷新页面后重试 |
| `422` | 文件为空、超过站点大小、格式不允许、伪装文件或图片损坏 |
| `429` | 频率超限：每个令牌每小时 120 张，网页会话每小时 300 张 |

### 其他接口

| 方法与路径 | 说明 |
|---|---|
| `POST /api/v1/upload` | 上传图片（Bearer Token 或已登录网页会话） |
| `GET /api/v1/stats` | 当前账号可访问图片的数量与占用统计 |
| `GET /api/v1/images` | 图片列表（管理员可见全部图片，普通用户仅自己的图片） |
| `DELETE /api/v1/images/{id}` | 删除单张图片（仅允许操作自己权限范围内的图片） |
| `POST /api/v1/images/batch-delete` | 批量删除图片（仅允许操作自己权限范围内的图片） |
| `POST /api/v1/auth/email-code` | 发送邮箱登录验证码（登录页使用） |

> 图片列表、删除与批量删除接口使用当前网页登录会话并校验 CSRF Token；API 令牌仅用于上传。

## 备份与恢复

管理员进入 **设置 → 备份**：

- **立即备份**：在 `data/backups/` 生成 `pixora-backup-YYYYMMDD-HHMMSS-manual.zip`，包含程序代码、`config/config.php`、`config/install.lock`、一致性数据库快照（`VACUUM INTO`）与 `public/uploads/` 下的本地图片与头像。使用云存储后上传的图片不包含在备份 ZIP 中，请在云服务商侧单独备份。
- **备份列表**：显示类型、时间、大小、版本、图片数与用户数，支持下载、删除与恢复。
- **恢复**：重新校验备份清单与文件 → 自动创建“恢复前自动备份” → 恢复程序代码、配置、数据库与上传图片；恢复失败会尝试回滚。恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态。
- **自动备份**：更新前生成“更新前自动备份”，恢复前生成“恢复前自动备份”，同样可下载、删除或手动恢复。

要求与提示：

- 需要 PHP 启用 `zip` 扩展，且 `data/` 可写。
- 备份目录位于 `public/` 之外，并带有 `.htaccess` 与 `index.html` 保护，无法通过网址直接访问。
- 备份归档包含数据库与 SMTP / GitHub / IAM / 云存储凭据，下载后请妥善保管。
- 也可以手动备份核心内容：

```bash
# 建议优先使用后台一致性快照备份；以下为命令行应急备份示例
tar -czf pixora-backup-$(date +%F).tgz config/config.php data/pixora.sqlite* public/uploads
```

迁移时，将项目目录连同 `config/config.php`、`data/`、`public/uploads/` 一起迁移；如域名或站点地址变化，在后台“站点信息”修改站点地址。

**重置安装**会清空全部图片与管理员信息，操作前请先备份：

```bash
rm -f config/config.php config/install.lock data/pixora.sqlite data/pixora.sqlite-wal data/pixora.sqlite-shm
rm -rf data/backups data/tmp data/update-check.json public/uploads/i/* public/uploads/avatars
```

然后重新访问 `/install`。

## 安全说明

- **站点根目录**：务必只把 `public/` 暴露给 Web 服务器，切勿将项目根目录设为站点根目录，否则 `config/`、`data/`、`app/` 可能被直接访问。
- **上传防护**：仅接受 JPG / PNG / WebP / GIF；`fileinfo` + `getimagesize` 双重校验；普通位图重新编码以清除元数据与夹带内容；上传目录禁止脚本执行。SVG、HTML、PHP 等一律拒绝。
- **传输安全**：生产环境建议全站启用 HTTPS，并在后台设置正确的站点地址。
- **账户安全**：密码使用 PHP `password_hash()` 存储；登录成功后重建会话；网页修改操作校验 CSRF Token；注册、登录失败、验证码发送与上传接口均有频率限制。
- **密钥保护**：`config/config.php`、`data/pixora.sqlite` 与备份文件包含敏感凭据（包括 SMTP 密码、GitHub / IAM Client Secret 与云存储访问密钥），请设置合适的文件权限，不要提交到 Git 或发送给他人。`app_key` 泄露后应立即更换。
- **云存储安全**：云存储凭据以明文保存在数据库中，请使用仅授权单个 Bucket/空间的最小权限子账号、API Token 或操作员，不要把主账号全权限密钥填入 Pixora；Endpoint 与访问域名默认强制 HTTPS，仅本机地址例外。删除云端文件依赖对应驱动仍保留有效配置，请勿在仍有云端图片时清空该驱动凭据。
- **更新安全**：仅允许 GitHub 官方更新域名与当前配置并启用的镜像域名；下载后校验大小、版本号、包结构与可用时的 SHA-256；更新前自动备份，写入失败自动回滚。国内镜像只应填写你自行部署并完全信任的地址。
- **漏洞报告**：如果发现安全问题，请通过 GitHub 仓库的 Security Advisories 私密报告，或在不暴露利用细节的前提下联系维护者；在修复发布前请勿公开披露。

## 常见问题

**宝塔面板提示 `open_basedir restriction in effect`，找不到 `app/bootstrap.php`？**  
站点根目录已正确指向 `public/`，但宝塔“防跨站攻击（open_basedir）”只允许访问网站目录，而程序需要读取上一级的 `app/`、`config/`、`data/`。二选一：

1. 宝塔面板 → 网站 → 站点设置 → 网站目录 → 关闭“防跨站攻击（open_basedir）”并保存；
2. 或保留防跨站攻击，把允许路径改成整个项目目录（推荐）。编辑站点根目录下的 `.user.ini`：

```ini
open_basedir=/www/wwwroot/pixora/:/tmp/
```

如果 `.user.ini` 改不动，先执行 `chattr -i /www/wwwroot/pixora/public/.user.ini`，修改后重启 PHP 或等待约 5 分钟刷新缓存。**不要把网站根目录改回项目根目录。**

同时确认运行用户对写入目录有权限（宝塔通常是 `www`）：

```bash
chown -R www:www /www/wwwroot/pixora/config /www/wwwroot/pixora/data /www/wwwroot/pixora/public/uploads
```

**访问 `/install` 出现 404 / 403？**  
确认站点根目录指向 `public/`，PHP 已正确解析 `index.php`；不支持重写时访问 `/index.php?r=/install`。

**上传提示超过服务器限制？**  
调大 `php.ini` 的 `upload_max_filesize` 与 `post_max_size`；Nginx 还需调大 `client_max_body_size`。设置页中的大小上限也必须不超过 PHP 限制。

**上传目录的 `.htaccess` 导致 500？**  
极少数主机会禁用 `.htaccess` 中的 `RemoveHandler` / `RemoveType`（需要 `AllowOverride FileInfo`）。可联系主机开启，或改用 Nginx 并按上方配置把 `/uploads/` 设为纯静态目录并拒绝脚本后缀。

**图片打不开或链接域名不对？**  
到 **设置 → 站点信息** 检查站点地址是否包含正确协议、域名和子目录（末尾不要带斜杠）。修改后新返回的链接立即使用新地址；已复制出去的旧链接不会自动改写。

**简洁链接失效了？**  
将 `config/config.php` 中的 `'pretty_urls' => true` 改为 `false`，站点会改用 `index.php?r=…` 兼容链接；或在 Web 服务器上补齐重写规则。

**邮箱验证码收不到？**  
先在 **设置 → 登录方式** 保存 SMTP 配置，再使用“发送测试邮件”检查。注意端口与加密方式要配对（465 + SSL，或 587 + STARTTLS）；很多邮箱需使用“授权码”而不是登录密码；再检查垃圾箱与发件人地址是否被 SMTP 服务允许。测试失败时页面会显示具体 SMTP 错误。

**GitHub 登录提示 redirect_uri 不匹配或授权失败？**  
到 **设置 → 登录方式** 复制 `Authorization callback URL`，确保与 GitHub OAuth App 中填写的地址完全一致（协议、域名、路径、查询参数都一致）。同时确认 PHP 已启用 `curl` 扩展、站点地址与浏览器实际访问地址一致；使用反向代理或自定义域名时尤其要注意。

**IAM 登录提示 Discovery 失败、redirect_uri 不匹配或首次授权后没有跳回？**

先确认 **设置 → 登录方式** 中的 IAM 服务地址是身份中心站点根地址且可访问 `/.well-known/openid-configuration`，回调地址与 IAM 应用登记的值完全一致（协议、主机、端口、路径、查询参数都一致），授权范围包含 `openid profile email`。Pixora 会校验 Discovery 的 `issuer`、端点来源与 ID Token 签名，因此身份中心的站点地址配置必须与后台填写一致。若使用自建 Origir IAM 1.4.1 及更早版本，请更新包含授权确认页 CSP 修复的版本，否则首次点击“同意授权”后浏览器可能拦截跳回子站的 302 重定向。确认 PHP 已启用 `curl` 与 `openssl` 扩展，并查看 `data/logs/app.log` 中的 `iam oauth` 日志。

**把账号密码登录关了，又无法用其他方式登录怎么办？**  
设置页会阻止当前管理员在未配置邮箱、GitHub 或 IAM 时关闭密码登录。若因手动修改数据库仍被锁住，可在服务器执行：

```bash
sqlite3 data/pixora.sqlite "UPDATE settings SET value='1' WHERE key='allow_password_login';"
```

然后重新访问登录页。

**检查更新提示失败或 GitHub API 受限？**  
默认只检测 GitHub Releases。若自行部署并启用了国内镜像，可通过镜像继续检测；若全部源失败，请检查服务器网络、DNS 与防火墙是否放行 `api.github.com` 及你填写的镜像域名，并确认镜像地址正确且已开启开关。GitHub 未登录 API 每小时约 60 次/IP，Pixora 会缓存检测结果；频繁手动点击“检查更新”可能触发暂时受限提示，等待后重试即可。

**云存储测试连接或上传失败怎么办？**  
先确认 PHP 已启用 `curl` 扩展，再检查 Endpoint / 上传地址、Bucket 名称、地域与访问域名是否正确，以及密钥是否具有该 Bucket 的对象上传与删除权限。测试连接会真实上传并删除一个 `pixora-connection-test/…` 测试对象，失败时页面会显示对应服务商返回的错误；本地模拟测试可使用 HTTP 的本机地址（`localhost` / `127.0.0.1`），其他地址必须 HTTPS。若 Bucket 未开启公共读或未绑定可访问的 CDN/自定义域名，上传可能成功但图片直链无法打开。

**切换到云存储后，旧图片链接会变吗？备份包含云端图片吗？**  
不会。每张图片记录自己的存储驱动与对象键，切换只影响之后上传的图片；旧图片继续从原存储位置加载与删除。站内备份 ZIP 只包含 `public/uploads/` 下的本地文件，云端原图与缩略图请在云服务商侧另行备份；备份数据库包含云存储配置与凭据，可在恢复后继续使用。

**头像上传失败或提示不支持？**  
头像需要 PHP 启用 `gd`（含 JPEG / PNG / GIF 支持，WebP 可选）与 `fileinfo` 扩展，并确保 `public/uploads/` 对 PHP 运行用户可写。支持 JPG / PNG / WebP / GIF，单张不超过 5 MB 且不能超过 PHP 的 `upload_max_filesize` / `post_max_size`；伪装成图片的文件会被拒绝。

**更新按钮是灰色的 / 更新提示目录不可写？**  
自动更新与备份需要 PHP `zip` 扩展；更新还会覆盖 `app/`、`dev/`、`public/` 与根目录的 `README.md`、`.gitignore`，这些文件需要对 PHP 运行用户可写。宝塔环境可执行（按实际目录调整）：

```bash
chown -R www:www /www/wwwroot/pixora/app /www/wwwroot/pixora/dev /www/wwwroot/pixora/public /www/wwwroot/pixora/data
```

`config/` 与 `public/uploads/` 在更新时不会被覆盖；如果开启了 `open_basedir`，确保允许路径包含整个项目目录。

**更新失败了会怎样？会不会丢图片？**  
更新只覆盖程序文件，不会修改 `config/`、`data/` 与 `public/uploads/`。下载包会校验域名、大小、版本号、结构与可用时的 SHA-256；覆盖前自动创建“更新前自动备份”。覆盖阶段写入失败会自动回滚；即使回滚失败，仍可在 **设置 → 备份** 手动恢复，或按备份 ZIP 中的 `app/`、`config/`、`data/pixora.sqlite`、`public/uploads/` 手工还原。

**后台备份保存在哪里？怎么恢复？**  
备份位于 `data/backups/`（`public/` 之外，不能通过网址直接访问），文件名为 `pixora-backup-日期时间-类型.zip`。在 **设置 → 备份** 可下载、删除或恢复；恢复会先自动创建“恢复前自动备份”。

**忘记管理员密码？**  
当前版本没有自助找回密码。可先备份数据库，然后使用 `password_hash()` 生成新哈希并更新 `users.password_hash` 字段；或清空 `users` 表及 `config/config.php`、`config/install.lock` 后重装（会丢失用户与图片索引，请先备份）。

## 本地开发

启动本地开发服务器：

```bash
php -S 127.0.0.1:8130 -t public dev/router.php
```

访问 `http://127.0.0.1:8130/install` 完成安装。需要测试较大文件时：

```bash
php -d upload_max_filesize=64M -d post_max_size=64M -S 127.0.0.1:8130 -t public dev/router.php
```

生成测试图片（输出目录可自定义，不要提交到版本库）：

```bash
php dev/make-samples.php /tmp/pixora-samples
```

### 发布新版本（维护者）

1. 更新 `app/bootstrap.php` 中的 `PIXORA_VERSION`，提交并创建与版本号一致的标签（如 `v1.6.0`）。
2. 在 GitHub 创建对应的正式 Release（不要勾选 Pre-release）。
3. 运行打包脚本生成发布包并作为 Release 附件上传：

   ```bash
   php dev/package.php
   # 默认输出到当前目录 pixora-<版本>.zip，也可传入输出路径：
   php dev/package.php ./pixora-1.6.0.zip
   ```

   发布包顶层目录为 `pixora/`，不包含 `config/config.php`、数据库、备份与用户上传图片。更新包内 `app/bootstrap.php` 的版本号必须与 Release 标签一致，否则会被拒绝更新。
4. Release 未上传 ZIP 附件时，Pixora 会回退到源提供的源码 zipball。
5. 如使用自建更新镜像，请同步 Release 与附件，并在校验通过后由管理员在后台手动启用。

## 目录结构

```text
pixora/
├─ public/                     # 站点根目录
│  ├─ index.php                # 唯一入口
│  ├─ .htaccess                # Apache 重写与入口配置
│  ├─ assets/                  # 本地 CSS / JS / 图标 / 字体
│  ├─ favicon.svg
│  └─ uploads/                 # 静态图片、缩略图与头像（禁止脚本执行）
├─ app/
│  ├─ Controllers/             # 安装、认证、OAuth、用户、上传、图库、设置、维护
│  ├─ views/                   # 服务端渲染模板
│  ├─ Application.php          # 路由与请求分发
│  ├─ ImageProcessor.php       # 校验、方向校正、重编码、缩略图
│  ├─ AvatarService.php        # 头像校验、居中裁剪、256×256 输出与旧文件清理
│  ├─ ImageService.php         # 图片业务与链接生成
│  ├─ StorageService.php       # 存储驱动选择、配置校验、云端写入与清理
│  ├─ Storage/                 # 本地 / OSS / COS / 七牛 / 又拍云 / S3 驱动与签名请求
│  ├─ Mailer.php               # 零依赖 SMTP 客户端
│  ├─ GitHub.php               # GitHub OAuth 客户端
│  ├─ UpdateService.php        # 双源检测、SHA-256 校验与自动更新
│  ├─ BackupService.php        # 完整备份、下载、恢复与更新前自动备份
│  ├─ Filesystem.php           # 目录复制 / 清理 / 可写检查
│  ├─ ZipUtil.php              # 安全 ZIP 解压（防目录穿越与符号链接）
│  ├─ Schema.php               # 建表与旧库自动迁移
│  ├─ Installer.php            # 安装落盘逻辑
│  └─ ...
├─ config/                     # 向导生成的配置与安装锁（不纳入版本库）
├─ data/                       # SQLite、日志、临时目录、备份与更新缓存（不纳入版本库）
│  ├─ backups/                 # 后台备份 ZIP（首次备份时创建）
│  └─ tmp/                     # 下载 / 解压与锁文件临时目录
├─ dev/                        # 本地路由与开发辅助脚本
├─ .gitignore
└─ README.md
```

## 版本边界与路线图

当前定位为个人与小团队的自托管图床，以下功能暂未支持：

- 单管理员 + 多普通用户；暂不支持多管理员分级权限或普通用户提权。
- 注册不发送邮箱验证邮件（验证码用于已有账号登录）；暂不支持自助找回密码。
- 暂不支持按用户设置存储配额或单用户上传大小（使用全局上传规则）。
- 已支持本地存储与阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云、S3 兼容对象存储；暂不支持 CDN 自动刷新、公开相册、标签、图片过期、分享密码与水印。对象存储的生命周期、跨区域复制与版本控制请在各云服务商控制台配置。
- 云存储驱动直接使用原生 HTTP 签名，不依赖厂商 SDK；不提供把历史本地图片批量迁移到云端的后台工具。
- 自动更新仅支持 GitHub Releases 或自建镜像同步的正式版本，不支持预发布通道、任意历史版本回滚（可使用备份恢复）或后台定时自动安装。
- 备份为整站本地文件与数据库的完整 ZIP，不支持增量备份、远程云存储上传，也不会打包云端对象存储中的图片；请定期下载到服务器之外保存，并在云服务商侧备份云端图片。
- 每张图片生成一个缩略图，不生成多尺寸响应式图片；原图保持原格式。
- SQLite 适合个人与小团队流量；图片数量很大或多人高并发写入时建议后续迁移到 MySQL 版本。

## 参与贡献

欢迎通过 Issue 反馈问题、提出建议，或提交 Pull Request：

1. 先搜索已有 Issue，避免重复；反馈问题时请说明 PHP 版本、Web 服务器、部署方式、复现步骤与报错信息。
2. 提交代码前请在本地完成安装、升级、上传、图库与 API 的回归验证。
3. 遵循项目现有风格：PHP 8.2+、`declare(strict_types=1)`、原生依赖、无构建步骤，不引入不必要的外部依赖。
4. 不要提交 `config/config.php`、`config/install.lock`、`data/` 下的数据库/日志/备份、`public/uploads/` 下的用户文件或任何密钥。
5. 涉及界面变更时，请同时检查桌面端与移动端的深浅色主题表现；涉及更新功能时，请勿在代码或文档中写入任何私有/公共镜像地址。

## 许可证

本仓库目前尚未包含 `LICENSE` 文件。在仓库所有者补充开源许可证之前，内容默认保留所有权利；如果计划作为标准开源项目接受外部贡献与再分发，建议先添加合适的许可证文件（例如 MIT 或 Apache-2.0）。

## 第三方资源

登录/注册页使用的 SmileySans、Space Grotesk 与 JetBrains Mono 字体文件位于 `public/assets/fonts/`，均按 SIL Open Font License 1.1 授权，随项目本地分发，不依赖外部 CDN。
