<?php

namespace app\components\softHub;

use app\models\SoftHits;
use DomainException;
use yii\db\Connection;
use yii\db\Query;

/** Обратный индекс слов, масок и обнаружений. Оценка служит для отбора, не является решением. */
final class Candidates
{
	private const POSTING_LIMIT = 40;

	/** Читает текущие данные при каждом поиске, в том числе после правки очередным заданием. */
	public function __construct(private Connection $db) {}

	private function cards(?array $ids = null): array
	{
		$query = (new Query())->select(['s.id','b.uuid','manufacturer'=>'m.name','s.descr','s.items','s.additional'])
			->from(['s'=>'soft'])->innerJoin(['m'=>'manufacturers'], 'm.id=s.manufacturers_id')
			->innerJoin(['b'=>'soft_hub_bindings'], 'b.soft_id=s.id')->indexBy('id')->orderBy('s.id');
		if ($ids !== null) $query->where(['s.id'=>$ids]);
		return $query->all($this->db);
	}

	private static function normalize(?string $text): string
	{
		return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($text ?? '')));
	}

	private static function features(array $row): array
	{
		$vendor = self::normalize($row['manufacturer']);
		$title = self::normalize($row['descr']);
		if ($vendor !== '' && str_starts_with($title, $vendor.' ')) $title = substr($title, strlen($vendor)+1);
		$words = array_fill_keys(explode(' ', $title), true);
		unset($words['']);
		// Сохраняем номер поколения, не уравниваем продукты после отсечения всех цифр.
		preg_match('/(?:^| )v?([0-9]{1,4})(?: |$)/u', $title, $match);
		$generation = $match[1] ?? null;
		$rules = $terms = $hits = $samples = [];
		foreach (explode("\n", (string)($row['items'] ?? '')) as $rule) {
			$rule = trim($rule);
			if ($rule === '') continue;
			$rules[hash('sha256', $rule)] = $rule;
			foreach (explode(' ', self::normalize($rule)) as $term) {
				if (mb_strlen($term) >= 3 && !is_numeric($term)) $terms[$term] = true;
			}
		}
		return compact('title','vendor','words','generation','rules','terms','hits','samples');
	}

	private static function keys(array $features): array
	{
		$keys = [];
		if ($features['title'] !== '') $keys[] = 'name:'.$features['title'];
		foreach ($features['words'] + $features['terms'] as $term=>$_) {
			if (is_numeric($term) || mb_strlen((string)$term) < 2) continue;
			$keys[] = 'word:'.$term;
			$keys[] = 'vendor:'.$features['vendor'].'/'.$term;
		}
		foreach (['rules','hits'] as $kind) {
			foreach ($features[$kind] as $hash=>$_) $keys[] = $kind.':'.$hash;
		}
		return $keys;
	}

	private static function score(array $a, array $b, bool $suggest): ?array
	{
		$score = 0;
		$reasons = [];
		$sameVendor = $a['vendor'] !== '' && $a['vendor'] === $b['vendor'];
		$differentVendor = !$sameVendor && $a['vendor'] !== '' && $b['vendor'] !== '';
		$sameRules = (bool)array_intersect_key($a['rules'], $b['rules']);
		$sameHits = (bool)array_intersect_key($a['hits'], $b['hits']);
		// В базе имя пакета обычно достаётся одному победителю, даже если его узнают обе маски.
		$overlap = !$suggest && !$sameHits && !$sameRules
			&& (self::covers($a, $b) || self::covers($b, $a));
		$common = array_intersect_key($a['words'], $b['words']);
		$ratio = count($common) / max(1, count($a['words'] + $b['words']));
		$sameName = $a['title'] !== '' && $a['title'] === $b['title'];
		$ruleTerms = $suggest && array_intersect_key($a['words'], $b['terms']);
		$differentGeneration = $a['generation'] !== null && $b['generation'] !== null && $a['generation'] !== $b['generation'];
		if (!$sameRules && !$sameHits && !$overlap) {
			if ($differentGeneration || (!$suggest && $differentVendor)) return null;
			if (!$sameName && !$ruleTerms && $ratio < ($suggest ? 0.25 : 0.5)) return null;
			if (!$sameName && !$ruleTerms && !array_filter(array_keys($common), static fn($t)=>!is_numeric($t))) return null;
		}
		if ($sameName) {
			$reasons[] = 'Совпадает название';
			$score += 48;
		} elseif ($common) {
			$reasons[] = 'Общие слова названия';
			$score += (int)round($ratio * 40);
		}
		if ($sameVendor) {
			$score += 15;
			$reasons[] = 'Один производитель';
		} elseif ($differentVendor) {
			$reasons[] = 'Разные производители';
		}
		if ($sameRules || $ruleTerms) {
			$score += $sameRules ? 45 : 12;
			$reasons[] = $sameRules ? 'Общая основная маска' : 'Слова из маски';
		}
		if ($sameHits || $overlap) {
			$score += 45;
			$reasons[] = $sameHits ? 'Совпадают обнаруженные имена пакетов' : 'Маска узнаёт обнаруженный пакет другой карточки';
		}
		if ($differentGeneration) {
			$score = min($score, 20);
			$reasons[] = 'Возможны разные поколения';
		}
		return ['score'=>min(100, $score), 'reasons'=>$reasons];
	}

	private static function covers(array $card, array $other): bool
	{
		if (!$card['rules'] || !$other['samples'] || !array_intersect_key($card['terms'], $other['terms'])) return false;
		foreach (array_slice($card['rules'], 0, 16) as $mask) {
			foreach ($other['samples'] as $name) {
				if (SoftHits::compare($mask, $name)) return true;
			}
		}
		return false;
	}

	private static function rank(array $rows, int $limit): array
	{
		usort($rows, static fn($a,$b)=>($b['assessment']['score'] ?? $b['score']) <=> ($a['assessment']['score'] ?? $a['score']));
		return array_slice($rows, 0, max(0, $limit));
	}

	/** Возвращает для ИИ только определения, без локальных ID, внутренних комментариев и сведений об ОС. */
	public function suggest(string $name, ?string $publisher = null, int $limit = 8): array
	{
		$manufacturer = (new Query())->select('m.name')->from(['d'=>'manufacturers_dict'])
			->innerJoin(['m'=>'manufacturers'], 'm.id=d.manufacturers_id')->where(['d.word'=>$publisher])->scalar($this->db);
		$needle = self::features(['manufacturer'=>$manufacturer ?: $publisher, 'descr'=>$name]);
		$rows = [];
		foreach ($this->cards() as $card) {
			$weight = self::score($needle, self::features($card), true);
			if (!$weight) continue;
			unset($card['id']);
			$rows[] = $card + $weight;
		}
		return self::rank($rows, min(20, $limit));
	}

	private function observed(array &$features): void
	{
		$query = (new Query())->select(['soft_id','hits'])->from('soft_hits')->where(['not',['hits'=>null]])->orderBy('id');
		foreach ($query->each(500, $this->db) as $row) {
			$id = $row['soft_id'];
			if (!isset($features[$id])) continue;
			$matches = json_decode($row['hits'], true);
			if (!is_array($matches)) continue;
			foreach ($matches as $match) {
				if (!is_string($match['string'] ?? null)) continue;
				$key = self::normalize($match['string']);
				if ($key === '') continue;
				$hash = hash('sha256', $key);
				$features[$id]['hits'][$hash] = true;
				if (count($features[$id]['samples']) < 4) {
					$features[$id]['samples'][$hash] = $match['string'];
					foreach (explode(' ', $key) as $term) {
						if (mb_strlen($term) >= 3 && !is_numeric($term)) $features[$id]['terms'][$term] = true;
					}
				}
			}
		}
	}

	/** Пара не зависит от порядка выбора, дат и локальных PK. */
	public static function key(array $left, array $right): array
	{
		$rows = [];
		foreach ([$left,$right] as $card) {
			Identity::check($card['uuid']);
			$rows[$card['uuid']] = [$card['manufacturer'],$card['descr'],$card['items'],$card['additional']];
		}
		if (count($rows) !== 2) throw new DomainException('Нужны разные карточки.');
		ksort($rows, SORT_STRING);
		return ['uuid_a'=>array_key_first($rows),'uuid_b'=>array_key_last($rows),'signature'=>Catalog::hash($rows)];
	}

	/** Отбор без побочных эффектов. Оценённые пары доступны оператору, но не попадают в повторную оценку. */
	public function pairs(int $limit = 100, bool $unassessed = false, bool $newOnly = false): array
	{
		$cards = $this->cards();
		$features = array_map([self::class,'features'], $cards);
		$this->observed($features);
		$decisions = (new Query())->from('soft_hub_pairs')->indexBy('signature')->all($this->db);
		$index = $rows = [];
		$limit = min(1000, max(1, $limit));
		foreach ($features as $id=>$item) {
			$neighbors = [];
			foreach (self::keys($item) as $key) {
				// Даже в каталоге из тысяч однотипных пакетов списки соседей ограничены.
				$neighbors += $index[$key] ?? [];
				$index[$key][$id] = true;
				if (count($index[$key]) > self::POSTING_LIMIT) unset($index[$key][array_key_first($index[$key])]);
			}
			foreach ($neighbors as $other=>$_) {
				$weight = self::score($features[$other], $item, false);
				if (!$weight) continue;
				$pair = self::key($cards[$other], $cards[$id]);
				$decision = $decisions[$pair['signature']] ?? null;
				if ($decision && ($newOnly || in_array($decision['state'], ['different','merged'], true))) continue;
				$assessment = ($decision['state'] ?? null) === 'assessed' ? $decision : null;
				if ($assessment && $unassessed) continue;
				$rows[] = $pair + $weight + ['left'=>$cards[$other], 'right'=>$cards[$id], 'assessment'=>$assessment];
			}
			if (count($rows) > 2*$limit) $rows = self::rank($rows, $limit);
		}
		return self::rank($rows, $limit);
	}

	/** Регистрирует новые пары без перезаписи оценки или принятого решения. */
	public function scan(int $limit = 100): int
	{
		return WriteGuard::run($this->db, function () use ($limit) {
			$pairs = $this->pairs($limit, false, true);
			foreach ($pairs as $pair) {
				$this->record(self::key($pair['left'],$pair['right']), 'pending', implode(', ', $pair['reasons']), 'ARMS', $pair['score']);
			}
			return count($pairs);
		});
	}

	/** Сохраняет оценку только для ещё не решённой пары с теми же определениями. */
	public function assess(array $pair, int $score, string $reason, string $author = 'LLM'): bool
	{
		if ($score < 0 || $score > 100) throw new DomainException('Оценка должна быть от 0 до 100.');
		return WriteGuard::run($this->db, function () use ($pair,$score,$reason,$author) {
			$cards = $this->cards([$pair['left']['id'],$pair['right']['id']]);
			if (count($cards) !== 2) return false;
			$key = self::key(...array_values($cards));
			if ($key['signature'] !== $pair['signature']) return false;
			$state = (new Query())->select('state')->from('soft_hub_pairs')->where($key)->scalar($this->db);
			if ($state && $state !== 'pending') return false;
			$this->record($key, 'assessed', $reason, $author, $score);
			return true;
		});
	}

	/** Сохраняется в транзакции просмотра/слияния под общей блокировкой. */
	public function record(array $key, string $state, string $reason, string $author, ?int $score = null): void
	{
		if (!$this->db->getTransaction() || !in_array($state, ['pending','assessed','different','merged'], true)) {
			throw new DomainException('Решение должно быть частью транзакции.');
		}
		if (trim($author) === '' || trim($reason) === '') throw new DomainException('Укажите автора и причину.');
		$data = compact('state','score','reason','author') + ['created_at'=>gmdate('Y-m-d H:i:s')];
		$this->db->createCommand()->upsert('soft_hub_pairs', $key + $data, $data)->execute();
	}
}
