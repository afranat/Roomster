<?php

declare(strict_types=1);

namespace App\Presenters;

use Nette;


final class HomepagePresenter extends Nette\Application\UI\Presenter
{
    private Nette\Database\Explorer $db;

    public function __construct(Nette\Database\Explorer $database)
    {
        $this->db = $database;
    }
    public function renderDefault(): void
    {
        $this->session->start();
        $this->session->destroy();   // kompletní smazání celé session
        $this->template->dungeons = $this->db
            ->table('dungeons');
    }
}
