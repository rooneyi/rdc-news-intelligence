<?php

declare(strict_types=1);

namespace App\Domain\Article;

final readonly class ArticleHash
{
    public string $value;

    public function __construct(string $value)
    {
        $trimmed = trim($value);
        if ('' === $trimmed) {
            throw new \InvalidArgumentException('Hash article vide.');
        }
        $this->value = $trimmed;
    }

    public static function fromContent(string $title, string $content, ?string $link = null): self
    {
        $payload = mb_strtolower(trim($title)."\n".trim($content)."\n".trim((string) $link));

        return new self(hash('sha256', $payload));
    }

    public function __toString(): string
    {
        return $this->value;
    }
    
}
