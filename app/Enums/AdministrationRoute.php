<?php

namespace App\Enums;

/** Vía de administración of a medication in a receta (decision 22-12-2026). */
enum AdministrationRoute: string
{
    case Oral = 'oral';
    case Sublingual = 'sublingual';
    case Topical = 'topical';
    case Intramuscular = 'intramuscular';
    case Intravenous = 'intravenous';
    case Inhaled = 'inhaled';
    case Ophthalmic = 'ophthalmic';
    case Otic = 'otic';
    case Nasal = 'nasal';

    public function label(): string
    {
        return match ($this) {
            self::Oral => 'Oral',
            self::Sublingual => 'Sublingual',
            self::Topical => 'Tópica',
            self::Intramuscular => 'Intramuscular',
            self::Intravenous => 'Intravenosa',
            self::Inhaled => 'Inhalada',
            self::Ophthalmic => 'Oftálmica',
            self::Otic => 'Ótica',
            self::Nasal => 'Nasal',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $route) => ['value' => $route->value, 'label' => $route->label()], self::cases());
    }
}
