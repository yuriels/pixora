# Pixora

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#环境要求)
[![SQLite](https://img.shields.io/badge/Database-SQLite-003B57?logo=sqlite&logoColor=white)](#技术栈)
[![No Build](https://img.shields.io/badge/build-none-2ea44f)](#技术栈)
[![Release](https://img.shields.io/github/v/release/yuriels/pixora?display_name=tag)](https://github.com/yuriels/pixora/releases)

轻量、零依赖的自托管多用户图床，使用原生 PHP 8.2+ 与 SQLite。无需 Composer、Node.js、Redis 或 Docker；上传后运行网页安装向导即可使用。

默认本地存储，也可切换阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云或 S3 兼容对象存储。配置、数据库和备份位于站点根目录之外，Web 服务器只需暴露 `public/`。

最新版本见 [GitHub Releases](https://github.com/yuriels/pixora/releases)。

## 特性

- **多用户**：单管理员 + 多普通用户，图片按账号隔离；管理员使用 `/app`，普通用户使用 `/u`。
- **上传处理**：点击选择、拖拽、`Ctrl + V` 粘贴、多文件队列；支持 JPG / PNG / WebP / GIF，真实类型双重校验，重新编码清除元数据并生成缩略图。
- **媒体库**：卡片浏览、搜索、格式与来源筛选、排序、详情与批量删除；复制原图/缩略图直链、Markdown、HTML、BBCode；顶部来源与接入项目标签可将网页上传、API 令牌和各接入项目的媒体分开查看与分组展示。
- **接入系统**：为外部站点创建独立接入令牌；博客等站点可在服务端通过 API 上传头图与正文图片，自动归档到媒体库；每个接入站点卡片独立显示该项目的媒体数量与最近上传预览。
- **登录方式**：账号密码、邮箱验证码、GitHub OAuth、IAM（OpenID Connect），后台独立开关。
- **IAM / OIDC**：填写 Issuer URL、Client ID、Client Secret 即可接入；自动 Discovery、授权码 + PKCE（S256）、RS256 ID Token 验签与 UserInfo；支持绑定及开放注册时自动建号。
- **云存储**：OSS、COS、Kodo、又拍云与 S3 兼容存储，原生 HTTP 签名直传，无厂商 SDK；每张图片记录自己的存储位置，切换不影响旧图片。
- **账户中心**：头像（自动裁剪 256×256，优先 WebP）、邮箱、密码、GitHub / IAM 绑定。
- **后台外观**：四套后台主题；侧栏支持圆角悬浮（默认）与直角贴边，默认毛玻璃白配色，另有 8 套配色可选；内容区卡片采用半透明磨砂效果；设置页标签栏与移动端侧栏随页面滚动，不遮挡内容面板，媒体卡片来源信息与操作按钮分层显示。
- **运维**：完整备份/恢复、后台自动更新、更新前自动备份、失败自动回滚；更新源支持双源自动选择、仅 GitHub 或仅自建镜像。
- **API**：Bearer Token 调用 `POST /api/v1/upload` 脚本上传；接入站点令牌可使用上传、列表与删除媒体接口。
- **零外部依赖**：CSS、JS、图标与字体全部本地分发，无构建步骤。

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | 8.2+（推荐 8.3 / 8.4） |
| 必需扩展 | `pdo_sqlite`、`gd`（JPEG / PNG / GIF）、`fileinfo`、`mbstring` |
| 可选扩展 | WebP；`zip`（备份、更新）；`curl`（GitHub / IAM 登录、云存储）；`openssl`（IAM 登录） |
| 数据库 | SQLite，无需单独安装 |
| Web 服务器 | Nginx、Apache 或支持 PHP 的虚拟主机 |
| 可选服务 | SMTP、GitHub、自建 IAM / OIDC、自建 cc-origir 更新镜像、云对象存储 |

上传格式为 **JPG、PNG、WebP、GIF**；不接受 SVG、HEIC、AVIF。

## 技术栈

原生 PHP 8.2+（`declare(strict_types=1)`、MVC / 服务端渲染）、SQLite（PDO / WAL / 自动迁移）、GD、原生 HTML / CSS / JS。无 Composer、npm 或构建步骤。

## 快速开始

1. 从 [Releases](https://github.com/yuriels/pixora/releases) 下载 `pixora-<版本>.zip` 并解压，例如到 `/var/www/pixora`。
2. **将站点根目录指向 `public/`**，不要指向项目根目录。
3. 设置写权限：

   ```bash
   sudo chown -R www-data:www-data config data public/uploads
   sudo find config data public/uploads -type d -exec chmod 775 {} \;
   sudo find config data public/uploads -type f -exec chmod 664 {} \;
   ```

4. 访问 `https://你的域名/install` 完成安装；不支持 URL 重写时访问 `/index.php?r=/install`。
5. 安装完成后自动登录，安装入口随即锁定。

安装向导会生成 `config/config.php`（建议权限 `0640`）、`config/install.lock` 与 `data/pixora.sqlite`。支持重写时启用简洁链接，否则自动回退到 `index.php?r=…`。

### Nginx 示例

```nginx
server {
    listen 80;
    server_name img.example.com;
    root /var/www/pixora/public;
    index index.php;
    client_max_body_size 64m; # 不小于 post_max_size

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # 上传目录仅返回静态文件，禁止脚本
    location ^~ /uploads/ {
        autoindex off;
        expires 30d;
        add_header Cache-Control "public, max-age=2592000, immutable";
        location ~* \.(php|phtml|phar|pht|cgi|pl|py|sh)$ { deny all; }
        try_files $uri =404;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock; # 按实际路径修改
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

Apache 将 `DocumentRoot` 指向 `public/` 并启用 `mod_rewrite` 即可；兼容链接模式下无需重写规则。

**子目录部署**：将 `/img` 映射到 `public/`（如 Nginx `alias /var/www/pixora/public/;`），安装时站点地址填写 `https://example.com/img`。

**PHP 建议**：`upload_max_filesize = 64M`、`post_max_size = 64M`、`memory_limit = 256M`、`max_execution_time = 60`；Nginx 的 `client_max_body_size` 不小于 `post_max_size`。

## 使用说明

### 登录与账户

| 方式 | 说明 |
|---|---|
| 账号密码 | 用户名或邮箱 + 密码 |
| 邮箱验证码 | 6 位验证码 10 分钟有效，最多尝试 5 次；不会自动注册，需配置 SMTP |
| GitHub OAuth | 开放注册时首次登录自动建号；未开放时仅允许已绑定账号登录 |
| IAM（OIDC） | 开放注册时自动建号；按 Issuer 与 `sub` 识别账号，仅邮箱已验证时写入 |

- 自动创建的账号使用随机占位密码；设置登录密码前不能解除 GitHub / IAM 绑定。
- 关闭密码登录前会校验当前管理员是否已有其他可用登录方式，避免被锁在门外。
- 后台 **设置 → 登录方式** 配置 SMTP、GitHub（回调地址、Client ID、Client Secret）与 IAM（Issuer URL、回调地址、Client ID、Client Secret）。公共客户端可留空 Secret，登录时自动使用 PKCE。
- 使用兼容链接时回调地址会带 `index.php?r=...`，请完整复制设置页显示的地址。IAM 的生产环境服务地址需使用 HTTPS（本机调试可用 `127.0.0.1` / `localhost`）。
- 账户中心 `/u/account`：头像、邮箱、密码与第三方账号绑定；`/app/users`：用户来源、状态、占用与停用/删除。

### 接入系统与媒体库

进入 **接入系统** 创建外部站点（如博客主站），系统会生成一次性接入令牌（前缀 `pxi_`，数据库只保存 SHA-256 哈希）。外部站点在自己的服务端调用接口上传图片，成功后图片自动进入 **媒体库**，并标记来源站点。

- **分开显示接入项目媒体**：接入系统页面中每个站点卡片会展示该项目的媒体数量与最近上传缩略图，并可一键进入该项目的媒体库视图。媒体库顶部提供「全部媒体 / 网页上传 / API 令牌 / 全部接入项目 / 各自接入项目」标签；选择「全部媒体」或「全部接入项目」时，不同来源与接入项目的媒体会分组显示并标注各自数量，也可以点击某个项目标签或分组右上角的「只看该项目」单独查看该项目媒体。
- **媒体库操作**：可按来源或接入项目筛选、搜索、按格式筛选与排序，查看详情、复制链接或批量删除；删除接入站点不会删除已上传的媒体，这些媒体会归入「已移除接入站点的媒体」分组。

- 上传：`POST /api/v1/media`，`multipart/form-data`，文件字段名 `file`，请求头 `Authorization: Bearer pxi_…`。
- 列表：`GET /api/v1/media`，只返回该接入令牌上传的媒体，支持 `q`、`format`、`sort`、`page`、`per_page`。
- 删除：`DELETE /api/v1/media/{id}`，只能删除该接入令牌上传的媒体。
- 每个接入令牌每小时最多上传 120 张；停用站点或轮换令牌后旧令牌立即失效；删除站点不会删除已上传的媒体。
- 接入令牌只应保存在外部站点的服务端，不要写入浏览器前端或公开仓库。可直接参考 [`examples/pixora-upload.php`](examples/pixora-upload.php) 中的 `pixora_upload()` 示例。
- 兼容链接模式下接口地址为 `/index.php?r=%2Fapi%2Fv1%2Fmedia`，接入系统页面会显示完整地址。

### 云存储

管理员进入 **设置 → 云存储** 选择驱动、填写凭据并点击 **测试连接**：

| 驱动 | 必填配置 |
|---|---|
| 阿里云 OSS | AccessKey ID、AccessKey Secret、Bucket、Endpoint |
| 腾讯云 COS | SecretId、SecretKey、Bucket、Region |
| 七牛云 Kodo | AccessKey、SecretKey、Bucket、访问域名 |
| 又拍云 | 操作员、操作员密码、服务名称 |
| S3 兼容 | Access Key、Secret Key、Bucket、Endpoint（AWS S3、R2、MinIO、B2 等） |

- Bucket 需允许公开读取，或绑定可访问的 CDN / 自定义域名；建议使用最小权限凭据。
- 新上传先暂存本机，云端成功后清理；失败自动回滚。切换驱动只影响后续上传，旧图片保持原存储位置与链接。
- 头像仍保存本地；云端图片不包含在站内备份 ZIP 中，请在云服务商侧另行备份。
- 云存储凭据保存在 `data/pixora.sqlite`，请保护数据库与备份。

### 后台外观

**设置 → 后台外观** 可调整管理台主题（印样白、夜航蓝、松石绿、暮光紫）、侧栏样式（圆角悬浮 / 直角贴边）与侧栏配色（毛玻璃白（默认）、跟随主题或其余 8 套配色）。右侧内容区的面板与小卡片使用半透明毛玻璃背景；设置页标签栏与移动端侧栏不吸顶，滚动时不会遮挡卡片内容。仅影响管理台，保存后立即生效。

## 升级

**后台自动更新（推荐）**：确认 PHP 已启用 `zip`，运行用户对 `app/`、`dev/`、`public/`、`data/` 可写；进入 **设置 → 版本更新 → 检查更新**，点击更新即可。更新仅覆盖程序文件，不修改 `config/`、`data/` 与 `public/uploads/`；更新前自动备份，写入失败自动回滚。

**手动升级**：先备份，再用新版覆盖 `app/`、`dev/`、`public/` 与 `README.md`，保留 `config/`、`data/`、`public/uploads/`。数据库会在首次访问时自动迁移。

**更新源模式**：设置 → 版本更新 → 更新源设置，可选「自动（优先镜像）」「自动（优先 GitHub）」「仅 GitHub Releases」「仅国内镜像」。国内镜像需自行部署 cc-origir 服务并填写自己的地址，不预置第三方镜像；仅允许官方域名与当前启用的镜像域名，生产环境强制 HTTPS。检查更新需要访问 `api.github.com`，结果会缓存（未登录 API 约 60 次/小时/IP）。

**1.6.x 升级说明**：从 1.5.x 升级到 1.6.0+ 会自动补齐 `users.iam_id`、`iam_issuer`、`iam_login` 与唯一索引；未配置 IAM 时不影响现有登录方式。1.6.1 修复 IAM 未启用简洁链接时 Discovery 返回 404 的问题。

**1.7.0 升级说明**：新增毛玻璃白侧栏配色并设为默认，右侧内容区卡片改为毛玻璃效果；已保存过后台外观设置的站点保持原侧栏配色，可在 **设置 → 后台外观** 中切换为「毛玻璃白」。

**1.8.0 升级说明**：新增接入系统与媒体库来源筛选，首次访问会自动创建 `integrations` 表并为 `images` 补齐 `integration_id` 列与索引；已有图片不受影响，原「图库」更名为「媒体库」。

**1.9.0 升级说明**：优化后台界面，修复设置页标签栏、移动端侧栏吸顶时遮挡卡片的问题；媒体库新增来源与接入项目标签，不同接入项目的媒体按项目分开显示并支持单独查看；接入系统页面新增每个项目的媒体预览。本次更新无需数据库迁移，直接覆盖程序文件即可。

## API

在 **设置 → API 令牌** 创建个人 API 令牌（前缀 `pxr_`，明文仅显示一次，数据库只存 SHA-256 哈希）。令牌只能上传，不能列出或删除图片；需要让外部网站接入并管理自己的媒体，请使用 **接入系统** 的 `pxi_` 令牌。

```bash
curl -X POST "https://img.example.com/api/v1/upload" \
  -H "Authorization: Bearer pxr_你的令牌" \
  -H "Accept: application/json" \
  -F "file=@photo.jpg"
```

成功返回 `201`，`data` 包含 `url`、`thumb_url`、`original_name`、`mime`、`width`、`height`、`size` 等字段及 `links`（Markdown / HTML / BBCode 等）。错误格式为 `{ "ok": false, "error": "说明" }`。

| 接口 | 说明 |
|---|---|
| `POST /api/v1/upload` | 上传图片（`pxr_` API 令牌、`pxi_` 接入令牌或网页会话） |
| `POST /api/v1/media` | 接入令牌上传图片到媒体库（字段 `file`） |
| `GET /api/v1/media` | 接入令牌列出本站点上传的媒体 |
| `DELETE /api/v1/media/{id}` | 接入令牌删除本站点上传的媒体 |
| `GET /api/v1/stats` | 当前账号图片数量与占用 |
| `GET /api/v1/images` | 图片列表（管理员全部，普通用户仅自己，支持 `source`、`integration_id` 来源筛选，并返回各来源与接入项目的 `source_counts` 计数） |
| `DELETE /api/v1/images/{id}` | 删除单张图片 |
| `POST /api/v1/images/batch-delete` | 批量删除图片 |

网页会话接口使用登录会话并校验 CSRF；`pxr_` 令牌仅用于上传；`pxi_` 接入令牌只能操作自己站点上传的媒体。兼容链接模式下接口地址为 `/index.php?r=%2Fapi%2Fv1%2Fupload`（媒体接口为 `/index.php?r=%2Fapi%2Fv1%2Fmedia`）。

## 备份与安全

- **备份/恢复**：**设置 → 备份** 创建完整 ZIP（代码、配置、数据库一致性快照与本地图片），位于 `data/backups/`，不可通过网址访问；恢复前自动再备份。备份包含第三方凭据，请妥善保管。
- **手动应急备份**：`tar -czf pixora-backup-$(date +%F).tgz config/config.php data/pixora.sqlite* public/uploads`。
- **安全基线**：只暴露 `public/`；生产环境启用 HTTPS；密码 `password_hash()` 存储；会话重建与 CSRF 校验；登录、注册、验证码与上传均有限流；上传目录禁止脚本执行。
- 云存储凭据以明文存于数据库，请使用单 Bucket 最小权限凭据；`config/config.php`、数据库与备份切勿提交到版本库。
- 发现安全问题请通过仓库 Security Advisories 私密报告，修复发布前请勿公开披露。

## 常见问题

**宝塔提示 `open_basedir restriction in effect`？**

站点根目录指向 `public/` 后，需关闭宝塔“防跨站攻击”，或把允许路径改为整个项目目录（推荐），例如 `.user.ini`：`open_basedir=/www/wwwroot/pixora/:/tmp/`。确认 `config/`、`data/`、`public/uploads/` 对运行用户可写；不要把网站根目录改回项目根目录。

**访问 `/install` 404/403？**

确认站点根目录指向 `public/`、PHP 正常解析 `index.php`；不支持重写时访问 `/index.php?r=/install`。

**上传提示超出服务器限制？**

调大 `upload_max_filesize`、`post_max_size` 与 Nginx `client_max_body_size`；后台设置的上限不能超过 PHP 限制。

**图片链接域名不对？**

到 **设置 → 站点信息** 修改站点地址（含协议与子目录，末尾不加斜杠）；旧链接不会自动改写。

**GitHub / IAM 登录失败？**

核对设置页显示的回调地址与应用登记值完全一致（含协议、域名、端口、路径与查询参数），确认已启用 `curl`、`openssl`，且站点地址与浏览器实际访问地址一致。IAM 还需确认服务地址可访问 Discovery（Pixora 会依次尝试 `/.well-known/openid-configuration` 与 `index.php?r=` 兼容地址），授权范围包含 `openid profile email`。若使用自建 Origir IAM 1.4.1 或更早版本，请更新包含授权确认页 CSP 修复的版本。

**关闭密码登录后被锁住？**

设置页会阻止管理员在未配置邮箱、GitHub 或 IAM 时关闭密码登录。若手动改库导致被锁，可执行 `sqlite3 data/pixora.sqlite "UPDATE settings SET value='1' WHERE key='allow_password_login';"`。

**更新按钮不可用或提示文件不可写？**

需要 PHP `zip` 扩展，且运行用户对 `app/`、`dev/`、`public/`、`data/`、`README.md`、`.gitignore` 可写。宝塔通常为 `www` 用户：`chown -R www:www /www/wwwroot/pixora/{app,dev,public,data}`。

**忘记管理员密码？**

当前版本不支持自助找回。先备份数据库，再用 `password_hash()` 生成新哈希更新 `users.password_hash`，或清空 `users` 表与安装文件后重装（会丢失用户与图片索引）。

## 本地开发

```bash
php -S 127.0.0.1:8130 -t public dev/router.php
# 大文件测试
php -d upload_max_filesize=64M -d post_max_size=64M -S 127.0.0.1:8130 -t public dev/router.php
# 生成测试图片（不要提交到版本库）
php dev/make-samples.php /tmp/pixora-samples
```

访问 `http://127.0.0.1:8130/install` 完成安装。

**发布新版本**：更新 `app/bootstrap.php` 的 `PIXORA_VERSION` → 提交并创建同名标签（如 `v1.9.0`）→ 运行 `php dev/package.php` 生成 `pixora-<版本>.zip` → 创建正式 Release 并上传附件（不要勾选 Pre-release）。发布包顶层目录为 `pixora/`，不含配置、数据库、备份与用户图片；包内版本号必须与标签一致。若使用镜像，请同步发布包。

## 目录结构

```text
pixora/
├─ public/                 # 站点根目录：index.php、assets/、uploads/
├─ app/
│  ├─ Controllers/         # 安装、认证、OAuth / IAM、上传、媒体库、接入系统、设置、维护
│  ├─ views/               # 服务端渲染模板
│  ├─ Storage/             # 本地 / OSS / COS / 七牛 / 又拍云 / S3
│  ├─ ImageProcessor.php   # 校验、方向校正、重编码、缩略图
│  ├─ IntegrationService.php # 接入令牌、来源校验与归属
│  ├─ StorageService.php   # 存储驱动与云端写入
│  ├─ Iam.php / GitHub.php # OIDC 与 GitHub OAuth
│  ├─ UpdateService.php    # 更新检测、校验与自动更新
│  ├─ BackupService.php    # 备份、恢复与自动备份
│  └─ Schema.php           # 建表与旧库迁移
├─ config/                 # 安装生成的配置与安装锁（不纳入版本库）
├─ data/                   # SQLite、日志、临时文件、备份与缓存（不纳入版本库）
├─ dev/                    # 本地路由、打包脚本
├─ examples/               # 外部站点接入示例
└─ README.md
```

## 版本边界

单管理员 + 多普通用户；不支持多管理员分级权限、自助找回密码、按用户配额、公开相册、标签、图片过期、分享密码、水印、CDN 自动刷新或历史图片批量迁移云端。自动更新仅支持正式版本；备份不支持增量或远端上传，且不包含云端图片。每张图片仅生成一个缩略图。SQLite 适合个人与小团队流量。

## 参与贡献

欢迎提交 Issue 或 Pull Request。反馈时请说明 PHP 版本、Web 服务器、部署方式与复现步骤；提交前请本地回归安装、升级、上传、媒体库、接入系统与 API，遵循现有代码风格，且不要提交 `config/config.php`、`data/`、`public/uploads/` 用户文件或任何密钥。

## 许可证与第三方资源

- 本仓库尚未包含 `LICENSE` 文件，在补充开源许可证前内容默认保留所有权利；如计划接受外部贡献与再分发，建议先添加 MIT 或 Apache-2.0。
- 登录/注册页字体 SmileySans、Space Grotesk 与 JetBrains Mono 位于 `public/assets/fonts/`，按 SIL Open Font License 1.1 授权，本地分发，不依赖外部 CDN。
