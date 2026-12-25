<?php
declare(strict_types=1);

use Random\Engine\Mt19937;
use Random\Randomizer;

const FIRST_NAMES = ['Ana', 'Ben', 'Carla', 'Daniel', 'Elif', 'Felix', 'Grace', 'Hugo', 'Ines', 'Jonas', 'Karim', 'Lena', 'Marco', 'Nadia', 'Omar', 'Paula',
    'Quinn', 'Rosa', 'Samir', 'Tara', 'Umar', 'Vera', 'Wendy', 'Xavier', 'Yara', 'Zoe', 'Amir', 'Bella', 'Chen', 'Dora', 'Emil', 'Fatima', 'Gabriel', 'Hana',
    'Ivan', 'Julia', 'Kofi', 'Lucia', 'Mateo', 'Nora', 'Oscar', 'Priya', 'Rafael', 'Sofia', 'Tomas', 'Valerie', 'Will', 'Yusuf', 'Aisha', 'Bruno'];
const LAST_NAMES = ['Adams', 'Becker', 'Costa', 'Diaz', 'Evans', 'Fischer', 'Garcia', 'Haddad', 'Ito', 'Jansen', 'Khan', 'Lopez', 'Moreau', 'Nielsen', 'Okafor',
    'Petrov', 'Quist', 'Rossi', 'Silva', 'Tanaka', 'Usman', 'Varga', 'Walsh', 'Xu', 'Young', 'Zimmer', 'Ahmed', 'Bianchi', 'Clarke', 'Dubois', 'Ekberg', 'Flores',
    'Gupta', 'Horvat', 'Ibarra', 'Jones', 'Kowal', 'Lindt', 'Mensah', 'Novak', 'Olsen', 'Park', 'Reyes', 'Santos', 'Torres', 'Vogel', 'Weber', 'Yilmaz', 'Benali', 'Cohen'];

/**
 * Tools for writing the database of a case. Every "random" choice comes from
 * the case's own seed, so building a case again gives exactly the same file.
 */
final class CaseMaker
{
    public readonly SQLite3 $db;
    private Randomizer $random;

    public function __construct(string $path, int $seed)
    {
        $this->db = new SQLite3($path);
        $this->db->enableExceptions(true);
        $this->db->exec('PRAGMA page_size = 1024; PRAGMA foreign_keys = ON; BEGIN');
        $this->random = new Randomizer(new Mt19937($seed));
    }

    public function finish(): void
    {
        $this->db->exec('COMMIT; VACUUM');
        $this->db->close();
    }

    /** Create a table: table('people', 'id INTEGER PRIMARY KEY, name TEXT NOT NULL'). */
    public function table(string $name, string $columns): void
    {
        $this->db->exec("CREATE TABLE $name ($columns)");
    }

    /** Add rows. Each row lists its values in the order of the table's columns. */
    public function insert(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $marks = implode(', ', array_fill(0, count(reset($rows)), '?'));
        $statement = $this->db->prepare("INSERT INTO $table VALUES ($marks)");
        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $statement->bindValue($index + 1, $value);
            }
            $statement->execute()->finalize();
            $statement->reset();
        }
    }

    public function int(int $from, int $to): int
    {
        return $this->random->getInt($from, $to);
    }

    public function chance(float $probability): bool
    {
        return $this->int(1, 1_000_000) <= $probability * 1_000_000;
    }

    public function pick(array $values): mixed
    {
        $values = array_values($values);
        return $values[$this->int(0, count($values) - 1)];
    }

    /** One key of ['key' => weight, ...]. */
    public function weighted(array $weights): string|int
    {
        $at = $this->int(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $at -= $weight;
            if ($at <= 0) {
                return $key;
            }
        }
        throw new LogicException('Weights must be positive');
    }

    public function shuffle(array $values): array
    {
        return $this->random->shuffleArray(array_values($values));
    }

    /** $count different values. */
    public function sample(array $values, int $count): array
    {
        return array_slice($this->shuffle($values), 0, $count);
    }

    /** $count different names, made by joining one part of each list. Names in $not are never used. */
    public function names(int $count, array $first, array $last, array $not = [], string $between = ' '): array
    {
        $all = [];
        foreach ($first as $a) {
            foreach ($last as $b) {
                $all[] = $a . $between . $b;
            }
        }
        $free = array_diff($all, $not);
        if (count($free) < $count) {
            throw new LogicException('Not enough names');
        }
        return $this->sample($free, $count);
    }

    /**
     * $count people with different names, numbered from 1: [1 => 'Ana Costa', ...]. $fixed puts
     * certain people at certain numbers. Nobody else gets one of these names.
     */
    public function people(int $count, array $fixed = []): array
    {
        $names = $this->names($count, FIRST_NAMES, LAST_NAMES, array_values($fixed));
        return array_replace(array_combine(range(1, $count), $names), $fixed);
    }

    /** Rows from a function that is called $count times with 1, 2, 3, ... */
    public static function rows(int $count, callable $row): array
    {
        return array_map($row, range(1, $count));
    }

    /** Sort rows by columns and put a new id in front of each: 1, 2, 3, ... */
    public static function numbered(array $rows, array $sortBy = [], int $first = 1): array
    {
        if ($sortBy !== []) {
            usort($rows, static function (array $a, array $b) use ($sortBy): int {
                foreach ($sortBy as $column) {
                    if (($a[$column] <=> $b[$column]) !== 0) {
                        return $a[$column] <=> $b[$column];
                    }
                }
                return 0;
            });
        }
        return array_map(static fn (array $row, int $index): array => [$first + $index, ...array_values($row)], $rows, array_keys($rows));
    }

    /** day('1854-08-31', 2) is '1854-09-02'. */
    public static function day(string $date, int $days): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify("$days days")->format('Y-m-d');
    }

    /** clock(125) is '02:05'. Minutes after midnight, also past the end of the day. */
    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }

    /** moment('1883-10-04', 1450) is '1883-10-05 00:10'. */
    public static function moment(string $date, int $minutes): string
    {
        return self::day($date, intdiv($minutes, 1440)) . ' ' . self::clock($minutes);
    }
}

/**
 * Every case in seed/cases/<field>/, in order. A single-player file is named 001-name.php,
 * a multiplayer file m001-name.php; both kinds count for themselves. The result is
 * '001' or 'm001' => definition.
 */
function case_sources(): array
{
    $cases = [];
    foreach (glob(__DIR__ . '/../database/seed/cases/*/*-*.php') as $path) {
        [$key, $slug] = explode('-', basename($path, '.php'), 2);
        if (isset($cases[$key]) || in_array($slug, array_column($cases, 'slug'), true)) {
            throw new LogicException("Number or name is used twice: $path");
        }
        $versus = $key[0] === 'm';
        $cases[$key] = (require $path) + [
            'mode'    => $versus ? 'versus' : 'solo',
            'chapter' => basename(dirname($path)),
            'number'  => (int) ltrim($key, 'm'),
            'slug'    => $slug,
            'hints'   => [],
        ];
    }
    uasort($cases, static fn (array $a, array $b): int => [$a['mode'], $a['number']] <=> [$b['mode'], $b['number']]);
    return $cases;
}
