<?php

namespace app\types;

use app\generation\context\AttributeContext;
use app\generation\generators\GeneratorInterface;
use app\models\base\ArmsModel;
use yii\web\View;

/**
 * Attribute type interface.
 *
 * IMPORTANT:
 * - Не смешиваем данные типа и метаданные конкретного атрибута (label/hint).
 * - Метаданные атрибута должны обрабатываться на уровне модели/формы,
 *   сюда передаются только параметры типа (typeParams).
 */
interface AttributeTypeInterface extends GeneratorInterface
{
	/** Начальный режим табличной колонки, false отключает переключатели. */
	public const GRID_WRAP_MODE = false;

	/**
	 * Уникальное имя типа (для логов/отладки/реестра).
	 */
	public static function name(): string;

	/**
	 * Рендер ввода (input) для атрибута.
	 * @param View $view куда рендерить
	 * @param ArmsModel $model какая модель
	 * @param string $attribute какой атрибут
	 * @param array $options параметры рендера (label/hint и т.д.)
	 */
	public function renderInput(\app\components\Forms\ActiveField $field, array $options = []): mixed;

	/**
	 * Типовой рендер значения атрибута в местах вывода (карточки view/item,
	 * свободная вёрстка). Контракт результата:
	 * - string — готовый HTML значения (рендер сам управляет переносами);
	 * - array — список готовых HTML-элементов, разделители расставляет
	 *   потребитель.
	 * Тип рендерит только значение; подача (карточка/заголовок/список) —
	 * забота потребителя. Пустое значение тоже подача: потребитель сам
	 * решает show_empty/message_on_empty и рендер типа НЕ вызывает.
	 * Ссылочные атрибуты значением не рендерятся: потребитель уводит их
	 * на объектный путь (renderItem) по метаданным, LinkType на попытку
	 * рендера бросает исключение.
	 * Дефолтная реализация (экранированное значение) — в BaseType.
	 * @param View $view куда рендерить
	 * @param ArmsModel $model какая модель
	 * @param string $attribute какой атрибут
	 * @param array $options параметры рендера (напр. outerClass)
	 */
	public function renderOutput(View $view, ArmsModel $model, string $attribute, array $options = []): mixed;

	/**
	 * Схема для API (OpenAPI/Swagger).
	 * возвращает массив ['type' => 'string', 'format' => 'date', 'example'=>'2023-12-12']
	 */
	public function apiSchema(): array;

	/**
	 * Класс колонки для Grid, либо null, чтобы оставить выбор вызывающему коду.
	 */
	public function gridColumnClass(): ?string;

	/**
	 * Примеры значений для документации.
	 */
	public function samples(): array;

	/**
	 * Diff двух значений атрибута для карточки изменений журнала истории
	 * (issue #194). Для типов-«списков» (отпечатки софта/железа и т.п.)
	 * вместо генерик-подачи «старое → новое» показываются только изменения.
	 * Контракт результата:
	 * - null — у типа нет собственного diff-представления (потребитель
	 *   падает на генерик: множества/«старое → новое»), в т.ч. если
	 *   значения не разобрались;
	 * - ['added'=>[], 'removed'=>[], 'changed'=>[]] — списки готовых
	 *   HTML-элементов: добавленные, выбывшие и обновлённые (пары
	 *   выбывший+добавленный, опознанные как одна сущность) элементы.
	 * Дефолтная реализация (null) — в BaseType.
	 */
	public function diffValues(?string $old, ?string $new): ?array;

	/**
	 * Типовая часть подсказки заполнения («как вводить») — лёгкий слой
	 * документации, см. ui-sources.md §0.1. Это данные типа (один текст на
	 * все атрибуты этого типа), а не метаданные атрибута. null — нет.
	 * Дефолтная реализация — в BaseType.
	 */
	public function inputHint(): ?string;

	/**
	 * Типовая часть подсказки поиска («как искать»): только отличия от
	 * общего синтаксиса поиска. null — нет. Дефолтная реализация — в BaseType.
	 */
	public function searchHint(): ?string;

	/**
	 * Генератор для данного типа атрибута (совместим с GeneratorInterface).
	 */
	public function generate(AttributeContext $context): mixed;

	/**
     * @return RuleDefinition[]
     */
    public function rules(AttributeRuleContext $context): array;
}
