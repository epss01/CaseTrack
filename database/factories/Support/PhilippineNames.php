<?php

namespace Database\Factories\Support;

class PhilippineNames
{
    /** @var list<string> */
    private const FIRST_NAMES = [
        'Ana Marie', 'Rogelio', 'Cristina', 'Ferdinand', 'Maribel',
        'Josefa', 'Elena', 'Ramon', 'Teresita', 'Ernesto',
        'Lourdes', 'Danilo', 'Imelda', 'Corazon', 'Benigno',
        'Leticia', 'Arturo', 'Marilou', 'Edgardo', 'Norma',
        'Reynaldo', 'Perlita', 'Alfredo', 'Divina', 'Nestor',
        'Rosalinda', 'Wilfredo', 'Milagros', 'Carlito', 'Erlinda',
        'Bienvenido', 'Aurora', 'Salvador', 'Remedios', 'Efren',
        'Consuelo', 'Rolando', 'Editha', 'Virgilio', 'Purificacion',
    ];

    /**
     * Excludes DemoDataSeeder staff surnames to prevent party/staff name collisions.
     *
     * @var list<string>
     */
    private const LAST_NAMES = [
        'Katigbak', 'Sumulong', 'Panganiban', 'Buenaventura', 'Lacsamana',
        'Ramos', 'Villanueva', 'Recto', 'Balingit', 'Dela Cruz',
        'Mendoza', 'Aquino', 'Cabrera', 'Delgado', 'Espinosa',
        'Fernandez', 'Gonzales', 'Hidalgo', 'Ilagan', 'Jimenez',
        'Lagman', 'Macaraig', 'Nolasco', 'Obispo', 'Pascual',
        'Reyes', 'Salazar', 'Tolentino', 'Uy', 'Valdez',
        'Ybanez', 'Zamora', 'Abad', 'Cortez', 'Diaz',
        'Enriquez', 'Bacolod', 'Quiambao', 'Sarmiento', 'Fuentes',
    ];

    /** @var array<string, list<string>> */
    private const RANKS_BY_AGENCY = [
        'PNP' => ['Pat', 'PCpl', 'PSSg', 'PMSg', 'PSMS', 'PLT', 'PCPT'],
        'BJMP' => ['JO1', 'JO2', 'JO3', 'SJO1', 'SJO2'],
        'BFP' => ['FO1', 'FO2', 'FO3', 'SFO1'],
        'AFP' => ['Pvt', 'PFC', 'Cpl.', 'Sgt.', 'SSgt.', '2Lt.', '1Lt.', 'Capt.'],
        'NBI' => ['SI I', 'SI II', 'SI III', 'Agent'],
    ];

    /** @var list<string> */
    private const CIVILIAN_TITLES = [
        'Brgy. Capt.', 'Brgy. Kag.', 'Brgy. Tanod', 'Councilor', '',
    ];

    public static function person(): string
    {
        return fake()->randomElement(self::FIRST_NAMES).' '.fake()->randomElement(self::LAST_NAMES);
    }

    public static function firstName(): string
    {
        return fake()->randomElement(self::FIRST_NAMES);
    }

    public static function lastName(): string
    {
        return fake()->randomElement(self::LAST_NAMES);
    }

    /**
     * @return list<string>
     */
    public static function uniformedAgencies(): array
    {
        return array_keys(self::RANKS_BY_AGENCY);
    }

    public static function officerOf(string $agency): string
    {
        return fake()->randomElement(self::RANKS_BY_AGENCY[$agency]).' '.self::person();
    }

    public static function civilianRespondent(): string
    {
        return trim(fake()->randomElement(self::CIVILIAN_TITLES).' '.self::person());
    }
}
