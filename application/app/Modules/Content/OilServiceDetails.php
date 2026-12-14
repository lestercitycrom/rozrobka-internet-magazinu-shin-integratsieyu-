<?php

namespace App\Modules\Content;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductMediaSource;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\ServicePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Parser\MarkdownParser;

/** Shared SEO block format. Keep the original oil-* media roles and Markdown keys for existing assignments. */
final class OilServiceDetails
{
    public const SLUG = 'oljeskift';

    public const LOCALES = ['nb', 'ru'];

    public static function supports(ServicePage $page): bool
    {
        return $page->slug === self::SLUG || filled($page->canonical_path);
    }

    private const MARKER = '/^<!-- oil-block:([a-f0-9]{16}) -->[ \t]*$/';

    /** @return array{intro: string, blocks: array<string, array{question: string, answer: string}>} */
    public static function parse(?string $body): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", $body ?? '');
        $lines = explode("\n", $source);
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $headings = [];

        foreach ((new MarkdownParser($environment))->parse($source)->children() as $node) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $headings[] = [$node->getStartLine() - 1, $node->getEndLine()];
            }
        }

        $intro = self::markdownSegment(array_slice($lines, 0, $headings[0][0] ?? count($lines)));
        $blocks = [];
        foreach ($headings as $index => [$start, $end]) {
            $question = trim(preg_replace('/^ {0,3}##(?:\s+|$)|\s+#+\s*$/', '', $lines[$start]) ?? $lines[$start]);
            // Setext headings can span several lines. Keep their text when converting to an editable question.
            if ($end - $start > 1) {
                $question = trim(implode(' ', array_slice($lines, $start, $end - $start - 1)));
            }
            $answerLines = array_slice($lines, $end, ($headings[$index + 1][0] ?? count($lines)) - $end);
            $key = null;
            if (preg_match(self::MARKER, $answerLines[0] ?? '', $marker)) {
                $key = $marker[1];
                array_shift($answerLines);
            }
            $answer = self::markdownSegment($answerLines);
            $seed = $question."\0".$answer;
            $key ??= substr(hash('sha256', $seed), 0, 16);
            for ($suffix = 1; isset($blocks[$key]); $suffix++) {
                $key = substr(hash('sha256', $seed."\0".$suffix), 0, 16);
            }
            $blocks[$key] = ['question' => $question, 'answer' => $answer];
        }

        return compact('intro', 'blocks');
    }

    private static function markdownSegment(array $lines): string
    {
        $start = 0;
        $end = count($lines);
        while ($start < $end && trim($lines[$start]) === '') {
            $start++;
        }
        while ($end > $start && trim($lines[$end - 1]) === '') {
            $end--;
        }

        return implode("\n", array_slice($lines, $start, $end - $start));
    }

    /** Store keys alongside changed Markdown, so moving or renaming questions never moves an assigned photo. */
    public static function compose(string $intro, array $blocks): string
    {
        $sections = $intro === '' ? [] : [$intro];
        foreach ($blocks as $key => $block) {
            $sections[] = "## {$block['question']}\n<!-- oil-block:{$key} -->".($block['answer'] !== '' ? "\n\n".$block['answer'] : '');
        }

        return implode("\n\n", $sections);
    }

    public static function heroRole(string $locale): string
    {
        return 'oil-hero-'.$locale;
    }

    public static function blockRole(string $locale, string $key): string
    {
        return 'oil-'.$locale.'-'.$key;
    }

    /** Limit the picker to active editorial images, excluding product-only and non-public assets. */
    public static function scopeImages(Builder $query): Builder
    {
        return $query->where('disk', 'public')->where('is_active', true)->where('mime', 'like', 'image/%')
            ->whereNotIn('id', ProductMediaSource::query()->select('media_asset_id')->whereNotNull('media_asset_id'))
            ->whereDoesntHave('assignments', fn (Builder $assignments) => $assignments->where('assignable_type', Product::class));
    }

    public static function canDisplay(?MediaAsset $asset): bool
    {
        return $asset !== null && $asset->is_active && $asset->disk === 'public' && str_starts_with($asset->mime, 'image/');
    }

    public static function fallbackPhoto(string $question, string $slug = self::SLUG, int $position = 0): string
    {
        if ($slug !== self::SLUG) {
            // Only customer-provided workshop, storage and fleet photos; no invented product photos.
            $photos = match ($slug) {
                'mobilt-dekkskift' => ['hero-service-desktop', 'workshop-alt', 'workshop', 'exterior', 'mobile-service', 'easytire-workshop-poster'],
                'dekkhotell' => ['workshop-alt', 'dekkhotell', 'workshop', 'mobile-service', 'exterior'],
                'tesla-og-elbil' => ['exterior', 'workshop', 'workshop-alt'],
                'omlegging-balansering' => ['workshop-alt', 'exterior', 'easytire-workshop-poster', 'workshop'],
                'dekkreparasjon', 'tpms-sensor' => ['workshop', 'easytire-workshop-poster', 'exterior'],
                'bilbatteri' => ['workshop-alt', 'mobile-service', 'workshop'],
                default => ['workshop-alt', 'exterior', 'easytire-workshop-poster', 'mobile-service'],
            };

            return $photos[$position % count($photos)].'.webp';
        }

        $question = Str::lower($question);

        return match (true) {
            Str::contains($question, ['hjemme', 'на выезде']) => 'exterior.webp',
            Str::contains($question, ['hvor ofte', 'как часто']) => 'workshop.webp',
            Str::contains($question, ['stilte spørsmål', 'частые вопросы']) => 'workshop-alt.webp',
            default => 'customer-oil-change.webp',
        };
    }
}
