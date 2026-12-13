<?php

namespace app\controllers;

use app\models\Manufacturers;

/**
 * ManufacturersController implements the CRUD actions for Manufacturers model.
 */
class ManufacturersController extends ArmsBaseController
{
	public $modelClass=Manufacturers::class;
	// Подсказываем, как избежать дубля при добавлении производителя.
	public $additionalCreateButton=' Варианты написания имени производителя ПО или оборудования добавляйте к одной записи.';
}
