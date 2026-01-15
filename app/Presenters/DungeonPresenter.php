<?php

declare(strict_types=1);

namespace App\Presenters;

use Nette;
use Nette\Application\UI\Form;
use Nette\Http\Session;
use Nette\Http\SessionSection;

final class DungeonPresenter extends Nette\Application\UI\Presenter
{
    private Nette\Database\Explorer $db;
    private SessionSection $progress;

    public function __construct(Nette\Database\Explorer $database, Session $session)
    {
        parent::__construct();
        $this->db = $database;
        $session->start();
        $this->progress = $session->getSection('dungeonProgress');
    }

    public function renderDefault(int $dungeonID, int $questID): void
    {
        $dungeon = $this->db->table('dungeons')->get($dungeonID);
        if (!$dungeon) {
            $this->error('Dungeon nenalezen.');
        }

        $quest = $this->db->table('quests')->get($questID);
        if (!$quest) {
            $this->error('Quest nenalezen.');
        }

        // načteme celé pole solved z session
        $allSolved = $this->progress->get('solved') ?? [];
        // splněné questy pro daný dungeon
        $solvedForDungeon = $allSolved[$dungeonID] ?? [];
        // je konkrétní quest splněný?
        $isSolved = !empty($solvedForDungeon[$questID]);

        $this->template->dungeon = $dungeon;
        $this->template->quest = $quest;
        $this->template->correct = $quest->result;
        $this->template->isSolved = $isSolved;
        $this->template->solved = $solvedForDungeon; // můžeš si případně vypsat / debugovat

        $this->template->edgesBack = $this->db
            ->table('edges')
            ->where('dungeon_id = ? AND end_id = ? AND enable_reverse = ?', $dungeonID, $questID, 1);

        $this->template->edgesFollow = $this->db
            ->table('edges')
            ->where('dungeon_id = ? AND begin_id = ?', $dungeonID, $questID);
    }

    protected function createComponentResultForm(): Form
    {
        $form = new Form;

        $form->addText('fresult', 'výsledek ')
            ->setRequired();

        $form->addSubmit('send', 'Odpovědět');

        // doporučený podpis callbacku: Form $form, \stdClass $values
        $form->onSuccess[] = [$this, 'resultFormSucceeded'];
        return $form;
    }

    public function resultFormSucceeded(Form $form, \stdClass $data): void
    {
        // dungeonID a questID vezmeme z URL parametrů
        $dungeonID = (int) $this->getParameter('dungeonID');
        $questID   = (int) $this->getParameter('questID');

        $quest = $this->db->table('quests')->get($questID);
        if (!$quest) {
            $this->error('Quest nenalezen.');
        }

        $userAnswer = trim((string) $data->fresult);
        $correctAnswer = trim((string) $quest->result);

        if ($userAnswer === $correctAnswer) {
            // načteme celé pole solved
            $allSolved = $this->progress->get('solved') ?? [];

            if (!isset($allSolved[$dungeonID])) {
                $allSolved[$dungeonID] = [];
            }

            // označíme quest jako splněný
            $allSolved[$dungeonID][$questID] = true;

            // uložíme zpět do session
            $this->progress->set('solved', $allSolved);

            $this->flashMessage('Správně! Úkol je splněný.', 'success');
        } else {
            $this->flashMessage('To nesedí, zkus to ještě jednou.', 'error');
        }

        $this->redirect('this');
    }
}
