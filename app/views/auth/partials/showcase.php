<section class="entry-showcase">
    <div class="entry-showcase-top">
        <span class="entry-brand"><?= brand_html('brand brand-dark', true) ?></span>
        <span class="entry-live"><i></i> 私有图床 · 运行中</span>
    </div>

    <div class="entry-hero">
        <p class="entry-kicker"><i></i> 自托管影像空间</p>
        <h1>你的图片，<br>只属于你的<br><span class="entry-hl">服务器。</span></h1>
        <p class="entry-lead">上传、整理、复制直链，都在自己的域名下完成。没有第三方，也没有藏在角落里的限制。</p>
    </div>

    <div class="entry-work" aria-hidden="true">
        <div class="work-tile work-tile-main">
            <div class="work-tile-head"><span>上传</span><span>POST /api/v1/upload</span></div>
            <div class="work-art">
                <svg viewBox="0 0 420 240" preserveAspectRatio="xMidYMid meet">
                    <rect x="52" y="36" width="216" height="148" fill="#171A42" stroke="rgba(242,243,247,.28)" stroke-width="1"/>
                    <rect x="78" y="58" width="216" height="148" fill="#5948F6"/>
                    <rect x="104" y="80" width="216" height="136" fill="#1AB6C9"/>
                    <rect x="104" y="80" width="216" height="136" fill="none" stroke="#0D0F2C" stroke-opacity=".35" stroke-width="1"/>
                    <circle cx="320" cy="62" r="28" fill="#FF6B3D"/>
                    <path d="M128 186l54-58 38 38 32-26 48 46" fill="none" stroke="#0D0F2C" stroke-width="6" stroke-linejoin="round"/>
                    <circle cx="158" cy="120" r="12" fill="#F2F3F7"/>
                    <g stroke="rgba(242,243,247,.2)" stroke-width="1">
                        <path d="M52 110h68"/><path d="M52 156h68"/>
                    </g>
                </svg>
            </div>
            <div class="work-tile-foot"><strong>拖拽、粘贴、批量上传</strong><span>自动生成缩略图</span></div>
        </div>
        <div class="work-tile work-tile-paper">
            <div class="work-tile-head"><span>图库</span><span>JPG · PNG · WebP · GIF</span></div>
            <div class="work-art-typo"><span>图</span><i></i></div>
            <div class="work-tile-foot"><strong>搜索、筛选、一键复制</strong></div>
        </div>
        <div class="work-tile work-tile-violet">
            <div class="work-tile-head"><span>直链</span><span>Markdown / HTML</span></div>
            <div class="work-code">
                <code>https://img.example.com/i/…</code>
                <span class="work-dot"></span>
                <span class="work-dot work-dot-cyan"></span>
            </div>
            <div class="work-tile-foot"><strong>每一张图片都有直链</strong></div>
        </div>
    </div>

    <div class="entry-showcase-foot">
        <span>PHP 8 · SQLite · GD</span>
        <span>Pixora <?= e(PIXORA_VERSION) ?></span>
    </div>
</section>
