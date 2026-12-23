<?php
declare(strict_types=1);

namespace Pixora\Storage;

interface StorageDriver
{
    public function id(): string;

    public function label(): string;

    /**
     * 上传本地文件到对象存储。
     *
     * @throws \RuntimeException 上传失败时抛出
     */
    public function put(string $key, string $localFile, string $mime): void;

    /**
     * 删除对象；对象不存在时也视为成功。
     *
     * @throws \RuntimeException 删除失败时抛出
     */
    public function delete(string $key): bool;

    /**
     * 生成可公开访问的对象 URL。
     */
    public function publicUrl(string $key): string;

    /**
     * 上传并删除一个临时测试对象，验证配置与权限。
     *
     * @throws \RuntimeException 测试失败时抛出
     */
    public function test(): void;
}
