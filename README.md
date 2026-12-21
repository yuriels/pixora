# Pixora · 自托管图床

给个人和小团队用的 PHP 图床：上传一个目录，浏览器里点几下向导就能用。图片直接由 Web 服务器作为静态文件返回，数据库和配置放在公共目录之外；不依赖 Composer、Node、Redis 或 Docker。

- 安装向导：环境自检 → 站点信息 → 管理员账号 → 自动写入配置、建库、锁定安装。
- 网页上传：点击选择、拖拽、`Ctrl + V` 粘贴截图、多文件队列、进度条、失败重试。
- 多用户与权限：管理员后台（`/app`）与普通用户独立工作台（`/u`）；图片按账号隔离，可在后台开关普通用户上传与新用户注册。
- 注册与登录：账号密码（用户名或邮箱）、邮箱验证码（SMTP）、GitHub OAuth；每种方式均可在后台开启/关闭并配置。普通用户可在账户中心修改头像、邮箱、密码和绑定 GitHub。
- 个人头像：在账户中心上传 JPG / PNG / WebP / GIF（≤ 5 MB），自动居中裁剪为 256×256 正方形并输出为 WebP（不支持 WebP 时回退 PNG / JPEG）；全站显示上传头像，可随时移除恢复首字母头像。
- 用户管理：后台查看用户与头像、图片数量与占用，停用/恢复账号，或删除用户及其图片与头像。
- 图片处理：校验真实类型与文件头、JPEG EXIF 方向校正、清除元数据、生成缩略图、保留 GIF / 动态 WebP 原文件。
- 图库管理：瀑布流网格、文件名/上传者搜索、格式筛选、排序、详情弹窗、一键复制多种格式链接、单张 / 批量删除。
- API：Bearer Token 上传，返回原图直链、缩略图直链、Markdown、HTML、BBCode。
- 版本更新：默认仅从 GitHub Releases 检测新版本；如你自行部署了 cc-origir 国内镜像，可在“更新源设置”填写自己的镜像地址并开启双源检测，自动选择较高版本、同版本优先国内镜像下载；下载后校验大小、版本号、包结构及 SHA-256，一键覆盖更新，更新前自动完整备份，失败自动回滚；后台可查看各更新源状态。
- 备份与恢复：一键创建包含程序代码、配置、数据库快照与全部上传图片的 ZIP 备份；支持下载、删除和一键恢复，恢复前自动再备份当前状态。
- 设置：站点名称与地址、上传规则、用户与访问、登录方式与 SMTP / GitHub 配置、版本更新与更新源设置、备份、管理员密码、API 令牌。
- 界面：全新展示风格的登录/注册页，后台概览与分区设置导航，普通用户独立界面，深浅色主题，所有资源本地化。

> 当前版本（1.3.0）定位为个人和小团队的自托管图床：单管理员 + 多普通用户、本地存储、SQLite。多管理员、相册、过期时间、对象存储等放在后续版本。

## 环境要求

| 项目 | 要求 |
|---|---|
| PHP | 8.2 或更高（推荐 8.3 / 8.4） |
| 扩展 | `pdo_sqlite`、`gd`（含 JPEG / PNG / GIF 支持）、`fileinfo`、`mbstring` |
| 可选 | WebP 支持（缩略图与头像优先输出 WebP；没有时自动回退为 JPEG / PNG）；`zip`（后台备份、恢复与自动更新需要）；`curl`（GitHub 登录与自动更新需要，未启用时自动更新会回退到 `allow_url_fopen` 流式请求） |
| 可选外部服务 | 任意支持 SMTP 的发信服务（开启邮箱验证码登录时使用，不需要额外 PHP 扩展）；GitHub 网络（检查版本、自动更新与 GitHub 登录）；可选：自行部署 cc-origir 国内镜像，并在后台“更新源设置”填写自己的镜像地址后启用 |
| Web 服务器 | Nginx、Apache 或支持 PHP 的虚拟主机 |
| 数据库 | 无需单独安装，使用 SQLite |

支持上传的格式：JPG、PNG、WebP、GIF。不支持 SVG（避免脚本注入）、HEIC 与 AVIF。

## 快速安装

1. 把项目上传到服务器，例如 `/var/www/pixora`。
2. **把站点根目录指向 `public/`**，不要指向项目根目录。
3. 确保 PHP 运行用户对以下目录有写权限：`config/`、`data/`、`public/uploads/`。
4. 浏览器访问 `https://你的域名/install`，按向导完成三步安装。
   - 如果服务器不支持 URL 重写，访问 `https://你的域名/index.php?r=/install` 也能进入安装向导。
5. 安装完成后会自动登录进入工作台，安装入口随即锁定。

向导第 2 步会探测服务器是否支持 URL 重写：支持时启用简洁链接（`/app/library`）；不支持时自动改用兼容链接（`/index.php?r=%2Fapp%2Flibrary`），功能不受影响，图片直链也不受影响。

### 从 1.0.x 升级到 1.1.0

1. 先用旧版本正常备份 `config/config.php`、`data/pixora.sqlite` 和 `public/uploads/`。
2. 用新版本覆盖项目文件，保留原有的 `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/`。
3. 首次访问站点时数据库会自动迁移：补齐用户邮箱/角色/状态/GitHub 字段、图片与 API 令牌归属、`email_codes` 表及索引。旧管理员自动保持管理员身份，旧图片与旧令牌自动归属该管理员。
4. 升级后默认保持原有行为：注册关闭、普通用户上传关闭、邮箱验证码和 GitHub 登录关闭。管理员登录后到“设置 → 用户与访问 / 登录方式”按需开启即可。

升级前仍建议备份数据库；不要删除 `data/pixora.sqlite`，否则会丢失图片索引。

### 从 1.1.x 升级到 1.2.0

1. 先在“设置 → 备份”点击“立即备份”并下载一份保存到服务器之外（或手动备份 `config/config.php`、`data/`、`public/uploads/`）。
2. 用 1.2.0 文件覆盖旧版本的 `app/`、`dev/`、`public/`、`README.md`，**保留** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/`。
3. 首次访问时无需数据库迁移（架构版本仍为 2），原有账号、图片、令牌和设置全部保留。
4. 进入“设置 → 版本更新 / 备份”即可使用新功能。`data/backups/` 与 `data/tmp/` 会在首次使用时自动创建。

> 1.2.0 起后台提供一键自动更新，后续版本可以直接在“设置 → 版本更新”完成升级，不需要再手工覆盖文件；前提是服务器已启用 `zip` 扩展且 PHP 运行用户对这些程序目录有写权限。

### 从 1.2.x 升级到 1.3.0

1. 建议先在“设置 → 备份”点击“立即备份”并下载一份保存到服务器之外。
2. 在“设置 → 版本更新”点击一键更新即可（1.2.0 起支持自动更新），也可以用 1.3.0 文件覆盖旧版本的 `app/`、`dev/`、`public/`、`README.md`，**保留** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/`。
3. 首次访问时数据库会自动迁移（架构版本升到 3）：只新增 `users.avatar` 字段，原有账号、图片、令牌和设置全部保留。
4. 1.3.0 曾在安装时默认启用国内镜像 `https://cc.origir.com` 与 GitHub Releases 双源检测更新（1.3.1 起已取消公共默认镜像，见下一节）。用户头像保存在 `public/uploads/avatars/`（首次上传时自动创建），替换、移除头像或删除用户时会清理旧文件。

### 从 1.3.0 升级到 1.3.1

1. 在“设置 → 版本更新”点击一键更新，或用 1.3.1 文件覆盖旧版本的 `app/`、`dev/`、`public/`、`README.md`，**保留** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/`。
2. 1.3.1 移除了公共默认镜像 `cc.origir.com`：国内镜像默认关闭，不再随安装预置任何第三方镜像地址。升级时数据库会自动清理 1.3.0 写入的出厂默认镜像设置（架构版本升到 4，仅清理该默认设置，不改动用户、图片、令牌等数据；管理员在 1.3.0 中自行填写的其他镜像地址会被保留）。
3. 如需国内镜像，请先在你自己的服务器部署 cc-origir（源码与说明见 cc-origir 项目），再进入“设置 → 版本更新 → 更新源设置”，填写**你自己部署的 cc-origir 站点地址**并开启开关后才会参与检测；未填写地址时开启会被拒绝。请只填写你自行部署并信任的地址。

### 目录权限示例

```bash
# 以 Debian / Ubuntu 的 www-data 为例，按实际 PHP 运行用户调整
sudo chown -R www-data:www-data config data public/uploads
sudo find config data public/uploads -type d -exec chmod 775 {} \;
sudo find config data public/uploads -type f -exec chmod 664 {} \;
```

安装向导会生成 `config/config.php`（建议权限 0640）和 `config/install.lock`；数据库是 `data/pixora.sqlite`。

### PHP 配置建议

在 `php.ini` 或主机面板的 PHP 设置中调整：

```ini
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 60
```

- 单张图片上限不能超过 `upload_max_filesize` 与 `post_max_size` 中较小的那个，安装向导和设置页都会按当前 PHP 限制校验。
- `post_max_size` 建议略大于 `upload_max_filesize`。
- 如果 Nginx 作为前端，`client_max_body_size` 也要不小于 `post_max_size`。

## Web 服务器配置

### Nginx（推荐）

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

配置 HTTPS 时加上证书并监听 443 即可。项目目录里的 `config/`、`data/`、`app/` 都不在 `root` 下，Nginx 不会直接访问到。

### Apache

- 把 `DocumentRoot` 指向 `public/`。
- 启用 `mod_rewrite` 并允许 `.htaccess`（`AllowOverride All` 或至少允许 `FileInfo`、`Indexes`、`AuthConfig`、`Limit`）。
- `public/.htaccess` 负责简洁链接；`public/uploads/.htaccess` 关闭脚本处理并拒绝脚本文件访问。
- 如果无法使用 `.htaccess`，向导会自动使用兼容链接，API 与页面仍可工作。

### 部署在子目录

可以放在 `https://example.com/img` 这样的子目录。需要把 `/img` 映射到项目的 `public/` 目录，例如 Nginx 使用 `alias /var/www/pixora/public/;`，或把项目 `public/` 的内容放到子目录位置。然后在安装向导里把“站点地址”写成 `https://example.com/img`。

## 使用说明

### 角色与入口

- **管理员**：访问 `/app`（上传、图库、用户、设置），可查看和管理所有用户的图片。
- **普通用户**：访问 `/u`（上传、我的图片、账户）。只能看到和操作自己的图片；管理员关闭普通用户上传后，普通用户仍可登录查看/删除已有图片，但无法上传。
- 登录后会自动按角色跳转；管理员也可以访问 `/u/account` 账号中心设置邮箱、绑定 GitHub。

### 注册与登录

登录页和注册页会根据后台开关显示可用方式：

- **账号密码登录**：输入用户名或邮箱 + 密码。关闭后登录页隐藏密码表单，普通用户注册页也不再显示账号密码注册。
- **邮箱验证码登录**：向已注册邮箱发送 6 位验证码，10 分钟内有效，单个验证码最多尝试 5 次；同一邮箱 60 秒内不能重复发送。只允许已存在且状态正常的账号登录，不会自动注册。需要先在后台完成 SMTP 配置。
- **GitHub 登录**：通过 GitHub OAuth 登录。站点开放注册时，首次 GitHub 登录会自动创建普通用户账号（随机占位密码，需要在账户中心设置密码后才能解除绑定）；未开放注册时只允许已绑定 GitHub 的账号登录。
- 同 IP 注册每小时最多 10 次；连续密码登录失败 5 次会限制 15 分钟；邮箱验证码和验证码校验都有独立频率限制。

### 上传页面

- 拖拽文件到光桌区域；或点击“选择图片”；或直接按 `Ctrl + V` 粘贴剪贴板里的截图。
- 可以一次选择多张图片，最多同时上传 2 张，其余自动排队。
- 上传完成后，每条记录可以选择复制为直链、Markdown、HTML 或 BBCode。
- “最近上传”和存储统计会自动刷新。

### 图库

- 管理员图库显示全部用户的图片并标注上传者，可按文件名或上传者搜索；普通用户图库只显示自己的图片。
- 支持按 JPG / PNG / WebP / GIF 筛选，以及按最新、最早、文件最大、文件名排序。
- 点击图片或“查看详情”打开大图弹窗，可复制直链、缩略图直链、Markdown、HTML、BBCode，查看尺寸、大小、上传来源、上传者等信息。
- 勾选卡片或“全选本页”后可批量删除；普通用户的删除 / 批量删除请求只能作用于自己的图片。
- 按 `/` 可以快速聚焦搜索框，`Esc` 关闭弹窗。

### 账户中心（`/u/account`）

- 修改个人头像：支持 JPG / PNG / WebP / GIF，单张不超过 5 MB（同时受 PHP 上传限制约束）；保存时在服务器端校验真实图片类型，居中裁剪为 256×256 正方形并重新编码输出为 WebP（服务器不支持 WebP 时回退 PNG / JPEG），保留透明底并清除 EXIF 等元数据。选择图片时浏览器会即时预览并先做格式 / 大小校验；新头像保存成功后自动删除旧头像，也可以点击“移除当前头像”恢复用户名首字母头像。头像会显示在个人空间顶部、管理台侧栏、账户页、设置页账号卡片与后台用户列表中。
- 修改登录邮箱（全站唯一，也会用于邮箱验证码登录）。
- 修改登录密码；GitHub 自动创建的账号首次设置密码不需要输入当前密码。
- 绑定或解除 GitHub。未设置密码的 GitHub 账号不能解除绑定，避免失去登录方式。

### 设置

设置页顶部有分区导航：站点、上传、用户与访问、登录方式、版本更新、备份、账号安全、API 令牌。

- **站点信息**：站点名称与站点地址。站点地址用于拼接图片直链和 GitHub 回调地址；修改后新返回的链接会立即使用新地址。地址的路径部分必须与安装位置一致（根目录部署不要带路径，子目录部署时带上子目录）。
- **上传规则**：单张大小上限、缩略图最长边（160–1600 px）、允许的格式。规则对管理员和普通用户一致，修改只影响之后上传的图片。
- **用户与访问**：
  - `允许新用户注册`：控制登录/注册页是否开放注册，以及 GitHub 首次登录是否自动建号。
  - `允许普通用户上传图片`：关闭后普通用户上传页会显示未开放提示，上传接口返回 403；管理员不受影响。
- **登录方式**：分别开启账号密码、邮箱验证码、GitHub 登录，至少保留一种。关闭账号密码登录前，当前管理员必须已设置邮箱或绑定 GitHub，并开启对应登录方式，避免把自己锁在门外。
  - **SMTP 配置**：服务器、端口、加密方式（SSL 常用 465，STARTTLS 常用 587，不要加密仅用于本地或内网中继）、用户名、密码/授权码、发件邮箱、发件人名称。密码字段不回显，留空表示保持已保存的密码。保存后可填写收件邮箱点击“发送测试邮件”。
  - **GitHub OAuth App**：到 GitHub → Settings → Developer settings → OAuth Apps 新建应用，把设置页显示的 `Authorization callback URL` 原样填入 GitHub。再填写 Client ID 与 Client Secret（Secret 同样不回显，留空保持不变）。需要 PHP 启用 `curl` 扩展。
  - 若使用兼容链接（`pretty_urls = false`），回调地址会带 `index.php?r=...` 查询参数，请在 GitHub 应用中完整复制设置页显示的地址。
- **版本更新**：
  - 进入设置页时自动检查新版本，结果缓存 6 小时（全部更新源失败时缓存 15 分钟），也可以点击“检查更新”立即刷新；发现新版本后侧栏底部也会出现提示。
  - 默认只检测 [GitHub Releases](https://github.com/yuriels/pixora/releases) 一个更新源。如需国内镜像，请自行部署 cc-origir，并在“版本更新 → 更新源设置”填写自己的镜像地址、开启开关后才会参与检测；未填写地址时不会启用国内镜像，也不会访问任何预设的第三方镜像。启用后同时检测 GitHub 与你填写的国内镜像：任一源无法访问时另一个源仍可正常检测；两边都可用时取版本号较高者，版本相同则优先选用国内镜像。页面会展示每个源的状态（已选用 / 可用 / 失败原因）。
  - 检测通过 GitHub API 兼容接口（`repos/yuriels/pixora/releases/latest`）完成，优先选择 Release 中的 `pixora-<版本>.zip` 附件，没有 ZIP 附件时回退到源提供的源码 zipball；国内镜像需填写你自行部署的 cc-origir 站点根地址，也可以填写完整的 `.../repos/{owner}/{repo}/releases/latest` 地址。
  - 更新源设置：在“版本更新 → 更新源设置”开关国内镜像、填写/修改自己的镜像地址。开启镜像前必须填写地址；生产环境镜像地址必须使用 HTTPS（仅 `127.0.0.1` / `localhost` 调试可使用 HTTP），保存后会校验地址格式并立即清空更新缓存，下次检测按新配置执行。留空并关闭开关即仅从 GitHub Releases 检测。
  - 安全提示：国内镜像只应填写你自行部署并完全信任的 cc-origir 地址；镜像本身被视为可信更新源，若使用不可信的公共镜像，可能面临服务被滥用、不可用或返回被篡改版本的风险。
  - 一键更新流程：下载到 `data/tmp/` → 校验压缩包大小、PK 头、安全与版本号（必须与 Release 标签一致且高于当前版本），若发布信息带 SHA-256（GitHub `digest` 或镜像 `digest` / `sha256` 字段）则同时校验下载文件的 SHA-256，不一致立即中止 → 自动创建“更新前自动备份” → 只覆盖 `app/`、`dev/`、`public/`（排除 `public/uploads/`）以及 `README.md`、`.gitignore` → 清理更新缓存与 OPcache。
  - 更新只替换程序文件，**不会修改** `config/config.php`、`config/install.lock`、`data/` 与 `public/uploads/` 中的任何内容；覆盖过程中若出现写入失败，会立即从更新前备份自动回滚。
  - 下载地址只允许 `api.github.com`、`github.com`、`codeload.github.com`、`objects.githubusercontent.com`、`release-assets.githubusercontent.com` 以及当前配置并启用的国内镜像域名（每一跳重定向都会重新校验），生产环境强制 HTTPS；未启用镜像时不会放行第三方域名。
  - 使用前提：PHP 已启用 `zip` 扩展，且 `app/`、`dev/`、`public/`、`data/` 对 PHP 运行用户可写；未启用 `curl` 时需允许 `allow_url_fopen`。环境不满足时页面会列出具体原因并禁用更新按钮。
  - GitHub API 未登录请求有速率限制（约每小时 60 次/IP），正常使用缓存不会触发；手动频繁点击“检查更新”可能收到暂时受限提示，可等待或依赖国内镜像源，稍后再试即可。
- **备份与恢复**：
  - “立即备份”会在 `data/backups/` 下生成 `pixora-backup-YYYYMMDD-HHMMSS-manual.zip`，内容包含程序代码、`config/config.php`、`config/install.lock`、一致性数据库快照（`VACUUM INTO`）和 `public/uploads/` 全部图片。
  - 备份列表显示类型、时间、大小、版本、图片数与用户数，支持下载到本地、删除，以及从备份恢复。
  - 恢复流程：重新校验备份清单与文件 → 自动创建“恢复前自动备份” → 恢复程序代码、配置、数据库与上传图片；恢复失败时会尝试用恢复前备份回滚。恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态。
  - 自动更新前会创建“更新前自动备份”，恢复前会创建“恢复前自动备份”，这些自动备份同样可以在列表中下载、删除或手动恢复。
  - `data/` 位于站点根目录（`public/`）之外，备份无法通过网页直接访问；下载接口需要管理员登录。备份归档含数据库与 SMTP / GitHub 密钥，下载后请妥善保管。
- **账号安全**：修改管理员密码（至少 10 位），并可从侧栏打开账号中心设置登录邮箱、绑定 GitHub。
- **API 令牌**：创建时明文只显示一次，数据库只保存 SHA-256 哈希。吊销后对应脚本立刻失效；令牌只能上传，不能列出或删除图片。令牌上传的图片归属创建它的管理员。

### 用户管理（`/app/users`）

- 显示所有账号的用户名与头像、邮箱、来源（管理员/账号密码/GitHub）、状态、图片数、占用、注册和最近登录时间。
- 可以停用/恢复普通用户：停用后无法登录，已登录会话立即失效，但已有图片直链仍然有效。
- 可以删除普通用户：会同时永久删除该用户的全部图片、缩略图、头像文件与索引，操作不可恢复；管理员账号与当前登录账号受保护，不能在这里停用或删除。

## API

在“设置 → API 令牌”创建令牌，然后上传：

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

错误返回 `{ "ok": false, "error": "说明" }`，常见状态码：

| 状态码 | 含义 |
|---|---|
| `201` | 上传成功 |
| `401` | 未登录，或 API 令牌无效 / 已吊销 / 所属账号已停用 |
| `403` | 普通用户上传功能已被管理员关闭 |
| `419` | 网页会话的 CSRF 校验失败，刷新页面重试即可 |
| `422` | 文件为空、超过站点大小、格式不允许、伪装文件或图片损坏 |
| `429` | 频率超限：每个令牌每小时 120 张，网页会话每小时 300 张 |

图片列表与统计接口按当前登录角色隔离：管理员看到全部图片（返回 `owner` 字段），普通用户只看到自己的图片；单张删除与批量删除同样只允许操作自己的图片。API 令牌只能由管理员在后台创建，上传的图片归属管理员。

安全规则：

- 只接受 JPG / PNG / WebP / GIF；用 `fileinfo` 与 `getimagesize` 双重校验，扩展名和请求里的 MIME 不可信。
- 普通位图会重新编码，因此不会保留 EXIF 等元数据，也能去掉夹带在图片尾部的额外内容；JPEG 方向会先校正。
- GIF 与动态 WebP 保留原始文件以维持动画；它们仍经过类型校验，并由 Web 服务器作为静态文件返回、禁止脚本执行。
- SVG、HTML、PHP 等文件一律拒绝。

## 备份、迁移与重装

### 后台备份（推荐）

管理员进入“设置 → 备份”：

- 点击“立即备份”生成完整 ZIP，保存在 `data/backups/`；可在列表中下载到本地、删除或恢复。
- 自动更新前会生成“更新前自动备份”，恢复前会生成“恢复前自动备份”。
- 恢复会覆盖程序、配置、数据库与上传图片；恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态。
- 需要 PHP 启用 `zip` 扩展，且 `data/` 可写；备份目录有 `.htaccess` 与 `index.html` 保护，且位于 `public/` 之外。

需要单独保存的核心内容：

- `config/config.php`：站点地址、密钥等配置
- `data/pixora.sqlite`：图片索引、用户账号、站点设置（含 SMTP 密码与 GitHub Client Secret，请妥善保管备份）
- `public/uploads/`：全部图片和缩略图

也可以继续用命令行备份：

```bash
# 手动一致性备份（后台备份使用的是一致性快照，推荐优先用后台功能）
tar -czf pixora-backup-$(date +%F).tgz config/config.php data/pixora.sqlite* public/uploads
```

迁移时把项目、上述三个位置和域名解析一起带过去即可；如果 `site_url` 变了，在设置里改成新地址。**重置安装**会清空全部图片和管理员信息，操作前先备份：

```bash
rm -f config/config.php config/install.lock data/pixora.sqlite data/pixora.sqlite-wal data/pixora.sqlite-shm
rm -rf data/backups data/tmp data/update-check.json public/uploads/i/*
```

然后重新访问 `/install`。

### 发布新版本（维护者）

后台更新默认读取 GitHub `https://api.github.com/repos/yuriels/pixora/releases/latest`；只有管理员自行部署 cc-origir 并在后台填写镜像地址、开启国内镜像后，才会同时读取该镜像的 `repos/yuriels/pixora/releases/latest`（cc-origir 与 GitHub Releases 同步）。只取最新正式 Release：

1. 更新 `app/bootstrap.php` 中的 `PIXORA_VERSION`（例如 `1.3.0`），提交并打标签 `v1.3.0`，推送标签。
2. 在 GitHub 创建 Release（tag 与版本号一致，不要勾选 Pre-release）。
3. 推荐运行 `php dev/package.php` 生成 `pixora-<版本>.zip` 并作为 Release 附件上传（压缩包内顶层目录为 `pixora/`，不含 `config/config.php`、`data/*.sqlite*`、备份与用户上传图片）。在 Release 说明或附件元数据中提供 SHA-256 时，Pixora 下载后会自动校验；cc-origir 会同步附件并返回 `digest` / `sha256`。
4. 如果 Release 没有上传 ZIP 附件，Pixora 会自动回退到源提供的源码 zipball；更新包内的 `app/bootstrap.php` 版本号必须与 Release 标签一致，否则会拒绝更新。

### 更新检查与下载的网络要求

- 检查版本需要访问 `api.github.com`，下载更新包需要访问 `github.com`、`codeload.github.com`、`objects.githubusercontent.com` / `release-assets.githubusercontent.com`；如自行启用了国内镜像，还需要能访问你填写的镜像地址。
- 服务器无法访问 GitHub 时，只要自行部署并启用的国内镜像可用，仍可正常检测并下载更新；全部更新源都失败时才显示失败原因并缓存 15 分钟，不影响图片上传、图库和其他功能。
- 生产环境更新源强制 HTTPS；只允许 GitHub 域名与当前配置并启用的国内镜像域名（包括重定向目标），其他域名一律拒绝；Pixora 不预置任何公共镜像域名。

## 本地开发

```bash
php -S 127.0.0.1:8130 -t public dev/router.php
```

访问 `http://127.0.0.1:8130/install`。需要测试较大文件时，在启动命令前加上 `-d upload_max_filesize=64M -d post_max_size=64M`。

生成测试图片（输出目录可自定义，不要提交到版本库）：

```bash
php dev/make-samples.php /tmp/pixora-samples
```

## 目录结构

```text
pixora/
├─ public/                 # 站点根目录
│  ├─ index.php            # 唯一入口
│  ├─ .htaccess            # Apache 重写与入口配置
│  ├─ assets/              # 本地 CSS / JS / 图标 / 字体
│  ├─ favicon.svg
│  └─ uploads/             # 静态图片与缩略图（禁止脚本执行）
├─ app/
│  ├─ Controllers/         # 安装、认证、OAuth、用户、上传、图库、设置、维护（更新/备份）
│  ├─ views/               # 服务端渲染模板
│  ├─ ImageProcessor.php   # 校验、方向校正、重编码、缩略图
│  ├─ AvatarService.php    # 头像校验、居中裁剪、256×256 输出与旧文件清理
│  ├─ ImageService.php     # 图片业务与链接生成
│  ├─ Mailer.php           # 零依赖 SMTP 客户端
│  ├─ GitHub.php           # GitHub OAuth 客户端
│  ├─ UpdateService.php    # GitHub Releases / 国内镜像双源检测、SHA-256 校验与自动更新
│  ├─ BackupService.php    # 完整备份、下载、恢复与更新前自动备份
│  ├─ Filesystem.php       # 目录复制/清理/可写检查
│  ├─ ZipUtil.php          # 安全的 ZIP 解压（防目录穿越与符号链接）
│  ├─ Schema.php           # 建表与旧库自动迁移
│  ├─ Installer.php        # 安装落盘逻辑
│  └─ ...
├─ config/                 # 向导生成的配置与安装锁（不纳入版本库）
├─ data/                   # SQLite、日志、临时目录、备份与更新缓存在此（不纳入版本库）
│  ├─ backups/             # 后台备份 ZIP（首次备份时创建）
│  └─ tmp/                 # 下载/解压与锁文件临时目录
├─ dev/                    # 本地路由与测试图片生成脚本
└─ README.md
```

## 常见问题

**宝塔面板提示 `open_basedir restriction in effect`，找不到 `app/bootstrap.php`？**  
这是因为网站根目录已经正确指向 `public/`，但宝塔的“防跨站攻击（open_basedir）”只允许访问站点目录，而程序需要读取上一级的 `app/`、`config/`、`data/`。二选一：

1. 宝塔面板 → 网站 → 站点设置 → 网站目录 → 关闭“防跨站攻击（open_basedir）”并保存；
2. 或保留防跨站攻击，把允许路径改成整个项目目录（推荐）。编辑站点根目录下的 `.user.ini`：

```ini
open_basedir=/www/wwwroot/imgurl/:/tmp/
```

如果 `.user.ini` 改不动，先执行 `chattr -i /www/wwwroot/imgurl/public/.user.ini`。修改后重启 PHP 或等待约 5 分钟缓存刷新。**不要把网站根目录改回项目根目录**，那会把 `config/`、`data/` 暴露到公网。

同时确认运行用户对写入目录有权限（宝塔的 PHP 用户通常是 `www`）：

```bash
chown -R www:www /www/wwwroot/imgurl/config /www/wwwroot/imgurl/data /www/wwwroot/imgurl/public/uploads
```

**访问 `/install` 出现 404 / 403？**  
确认站点根目录指向 `public/`，并且 PHP 已正确解析 `index.php`。不支持重写时直接访问 `/index.php?r=/install`。

**上传提示超过服务器限制？**  
调大 `php.ini` 的 `upload_max_filesize` 和 `post_max_size`；Nginx 还要调大 `client_max_body_size`。设置页里的大小上限也必须不超过 PHP 的限制。

**上传目录里的 `.htaccess` 导致 500？**  
极少数主机会禁用 `.htaccess` 中的 `RemoveHandler` / `RemoveType`（需要 `AllowOverride FileInfo`）。可以联系主机开启，或改用 Nginx 按上面的配置把 `/uploads/` 设为纯静态目录并拒绝脚本后缀。

**图片打不开或链接域名不对？**  
到“设置 → 站点信息”检查站点地址是否包含正确协议、域名和子目录，末尾不要带斜杠。修改后新返回的链接会立即使用新地址；已经复制出去的旧链接不会自动改写。

**简洁链接失效了？**  
把 `config/config.php` 里的 `'pretty_urls' => true` 改为 `false`，站点会改用 `index.php?r=…` 形式的兼容链接；或在 Web 服务器上补齐重写规则。

**邮箱验证码收不到？**  
先在“设置 → 登录方式”保存 SMTP 配置，再用“发送测试邮件”检查。注意端口和加密方式要配对（465 + SSL，或 587 + STARTTLS）；很多邮箱服务需要使用“授权码”而不是登录密码；再检查垃圾箱与发件人地址是否被 SMTP 服务允许。测试邮件失败时，页面会显示具体 SMTP 错误（例如认证失败或连接超时）。

**GitHub 登录提示 redirect_uri 不匹配或授权失败？**  
到“设置 → 登录方式”复制 `Authorization callback URL`，确保与 GitHub OAuth App 中填写的地址**完全一致**（协议、域名、路径、查询参数都一致）。同时确认 PHP 已启用 `curl` 扩展、站点地址在“站点 → 站点信息”里是浏览器实际访问的地址。使用反向代理或自定义域名时尤其要注意。

**把账号密码登录关了，又无法用其他方式登录怎么办？**  
设置页会阻止当前管理员在未配置邮箱/GitHub 时关闭密码登录。如果因为数据库被手动修改等原因仍然锁住，可在服务器上执行：

```bash
sqlite3 data/pixora.sqlite "UPDATE settings SET value='1' WHERE key='allow_password_login';"
```

然后重新访问登录页。

**检查更新提示失败或 GitHub API 受限？**  
默认只检测 GitHub Releases；如果你自行部署了 cc-origir 并在“设置 → 版本更新 → 更新源设置”填写了自己的镜像地址且开启镜像，则会同时检测 GitHub 与你的国内镜像，任一方可访问即可正常检测。如果所有更新源都失败，请检查服务器网络、DNS 与防火墙是否放行 `api.github.com` 和你填写的镜像域名，并确认镜像地址填写正确、已开启开关。GitHub 未登录 API 每小时约 60 次/IP，Pixora 会把结果缓存 6 小时；频繁手动点击“检查更新”可能触发“请求次数暂时受限”，可等待或使用你自行部署的国内镜像。检查失败不会影响上传、图库等正常功能。

**头像上传失败或提示不支持？**  
头像需要 PHP 启用 `gd`（含 JPEG / PNG / GIF 支持，WebP 支持可选）与 `fileinfo` 扩展，并确保 `public/uploads/` 对 PHP 运行用户可写（头像保存在 `public/uploads/avatars/`）。支持 JPG / PNG / WebP / GIF，单张不超过 5 MB 且不能超过 PHP 的 `upload_max_filesize` / `post_max_size`；上传时会校验真实图片类型并重新编码，伪装成图片的文件会被拒绝。

**一键更新按钮是灰色的 / 更新提示目录不可写？**  
自动更新和备份需要 PHP 启用 `zip` 扩展；更新还会覆盖 `app/`、`dev/`、`public/` 与根目录的 `README.md`、`.gitignore`，这些文件需要对 PHP 运行用户可写。宝塔环境可执行（按实际目录调整）：

```bash
chown -R www:www /www/wwwroot/imgurl/app /www/wwwroot/imgurl/dev /www/wwwroot/imgurl/public /www/wwwroot/imgurl/data
```

`config/` 与 `public/uploads/` 在更新时不会被覆盖；如果 `open_basedir` 已开启，确保允许路径包含整个项目目录（见上一条）。

**更新失败了会怎样？会不会丢图片？**  
更新只覆盖程序文件，不会修改 `config/`、`data/` 与 `public/uploads/`。下载的压缩包会校验域名、版本号与结构；覆盖前会自动创建一份“更新前自动备份”。如果覆盖阶段写入失败，会自动从该备份恢复程序文件。即使自动回滚也失败，仍可在“设置 → 备份”手动恢复，或按备份 ZIP 中的 `app/`、`config/`、`data/pixora.sqlite`、`public/uploads/` 手工还原。

**后台备份保存在哪里？怎么恢复？**  
备份位于项目目录的 `data/backups/`（`public/` 之外，不能直接通过网址访问），文件名为 `pixora-backup-日期时间-类型.zip`。在“设置 → 备份”可以下载、删除或点击“恢复”。恢复会覆盖程序、配置、数据库与上传图片，并先自动创建“恢复前自动备份”；恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态。恢复大站点时请耐心等待并确保 `data/` 有足够空间。

**忘记管理员密码？**  
当前版本没有自助找回密码（邮箱验证码登录也需要先知道邮箱）。可以备份数据库后，用 `php -r` 生成新的 `password_hash()` 并更新 `users.password_hash` 字段；或者清空 `users` 表及 `config/config.php`、`config/install.lock` 后重装（会丢失用户与图片索引，请先备份）。

## 当前版本边界

- 单管理员 + 多个普通用户；管理员之间暂不支持分级权限或互相管理，普通用户的角色不能提升为管理员。
- 注册时不发送邮箱验证邮件（邮箱验证码用于已存在账号登录）；暂不支持自助找回密码。
- 暂不支持按用户设置存储配额或单用户上传大小（使用全局上传规则）；图片默认按账号隔离，不提供公开相册或分享页。
- 仅本地存储；暂不支持对象存储、CDN 自动刷新、相册、标签、图片过期、分享密码和水印。
- 自动更新只支持本仓库 GitHub Releases / 国内镜像同步的正式版本，不支持预发布通道、回滚到任意历史版本（可用备份恢复），也不提供后台定时自动安装；检测是进入后台设置页时自动进行的。
- 备份为整站完整 ZIP，不做增量备份或远程云存储上传；请定期下载到服务器之外保存。
- 不生成多尺寸响应式图片；每张图片生成一个缩略图，原图保持原格式。
- 图片数量很大（数万张以上）或多人同时写入时，建议后续迁移到 MySQL 版本。

## 第三方资源

登录/注册页使用的 SmileySans、Space Grotesk 与 JetBrains Mono 字体文件位于 `public/assets/fonts/`，均按 SIL Open Font License 1.1 授权，随项目本地分发，不依赖外部 CDN。
