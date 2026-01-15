<?php

declare(strict_types=1);

namespace App\Presenters;

use Nette;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Form;
use Nette\Utils\ArrayHash;

final class EditorPresenter extends Presenter
{
    private Nette\Database\Explorer $db;

    public function __construct(Nette\Database\Explorer $database)
    {
        parent::__construct();
        $this->db = $database;
    }

    // ====== už máš ======
    public function renderDefault(int $dungeonID): void
    {
        $dungeon = $this->db->table('dungeons')->get($dungeonID);
        if (!$dungeon) {
            $this->error('Dungeon nenalezen.');
        }

        $edges = $this->db->table('edges')
            ->where('dungeon_id', $dungeonID);

        $questIds = [];
        foreach ($edges as $edge) {
            $questIds[$edge->begin_id] = $edge->begin_id;
            $questIds[$edge->end_id]   = $edge->end_id;
        }

        if ($dungeon->startQuestId !== null) {
            $questIds[$dungeon->startQuestId] = $dungeon->startQuestId;
        }

        if ($questIds) {
            $quests = $this->db->table('quests')
                ->where('id', array_values($questIds))
                ->order('id');
        } else {
            $quests = $this->db->table('quests')->where('1 = 0');
        }

        $this->template->dungeon = $dungeon;
        $this->template->quests  = $quests;
    }

    public function renderNewQuest(int $dungeonID): void
    {
        $dungeon = $this->db->table('dungeons')->get($dungeonID);
        if (!$dungeon) {
            $this->error('Dungeon nenalezen.');
        }

        // quest, za který chceme nový navázat (může i nebýt)
        $beginQuestID = $this->getParameter('beginQuestID');
        $beginQuest = null;

        if ($beginQuestID !== null) {
            $beginQuest = $this->db->table('quests')->get((int) $beginQuestID);
        }

        $this->template->dungeon = $dungeon;
        $this->template->beginQuest = $beginQuest;
    }


    // ====== NOVÉ: detail questu ======

    public function renderQuest(int $dungeonID, int $questID): void
    {
        $dungeon = $this->db->table('dungeons')->get($dungeonID);
        if (!$dungeon) {
            $this->error('Dungeon nenalezen.');
        }

        $quest = $this->db->table('quests')->get($questID);
        if (!$quest) {
            $this->error('Quest nenalezen.');
        }

        // hrany z tohoto questu
        $edgesFrom = $this->db->table('edges')
            ->where('dungeon_id', $dungeonID)
            ->where('begin_id', $questID);

        // hrany, které vedou DO tohoto questu (pro přehled)
        $edgesTo = $this->db->table('edges')
            ->where('dungeon_id', $dungeonID)
            ->where('end_id', $questID);

        $this->template->dungeon  = $dungeon;
        $this->template->quest    = $quest;
        $this->template->edgesFrom = $edgesFrom;
        $this->template->edgesTo   = $edgesTo;
    }
    /**
     * Stránka pro vytvoření nové jeskyně (dungeonu).
     */
    public function renderNewDungeon(): void
    {
        // tady teď nic speciálního nepotřebuješ,
        // jen šablona s {control dungeonForm}
    }
    // ====== Formulář pro úpravu questu ======

    protected function createComponentQuestForm(): Form
    {
        $form = new Form;

        $form->addText('name', 'Název')
            ->setRequired('Zadej název questu.');

        $form->addTextArea('description', 'Popis');

        $form->addText('result', 'Správný výsledek');

        $form->addText('image', 'Obrázek (soubor / název)');

        $form->addText('link', 'Odkaz');

        $form->addTextArea('latex', 'LaTeX / zadání');

        $form->addSubmit('save', 'Uložit quest');

        $form->onSuccess[] = function (Form $form, array $values): void {
            $questID = (int) $this->getParameter('questID');

            $quest = $this->db->table('quests')->get($questID);
            if (!$quest) {
                $this->error('Quest nenalezen.');
            }

            $quest->update([
                'name'        => $values['name'],
                'description' => $values['description'],
                'result'      => $values['result'],
                'image'       => $values['image'],
                'link'        => $values['link'],
                'latex'       => $values['latex'],
            ]);

            $this->flashMessage('Quest byl uložen.', 'success');
            $this->redirect('this');
        };

        // předvyplnění
        $questID = (int) $this->getParameter('questID');
        if ($questID) {
            $quest = $this->db->table('quests')->get($questID);
            if ($quest) {
                $form->setDefaults([
                    'name'        => $quest->name,
                    'description' => $quest->description,
                    'result'      => $quest->result,
                    'image'       => $quest->image,
                    'link'        => $quest->link,
                    'latex'       => $quest->latex,
                ]);
            }
        }

        return $form;
    }

    // ====== Formulář pro vytvoření hrany (edge) ======

    protected function createComponentEdgeForm(): Form
    {
        $form = new Form;

        $dungeonID = (int) $this->getParameter('dungeonID');
        $questID   = (int) $this->getParameter('questID');

        // seznam questů, do kterých můžeme vést hranu
        // (klidně zatím všechny questy; případně můžeš omezit jen na ty v daném dungeonu)
        $options = [];
        foreach ($this->db->table('quests')->order('id DESC') as $q) {
            $options[$q->id] = sprintf('%d: %s', $q->id, $q->name);
        }

        $form->addSelect('end_id', 'Cílový quest', $options)
            ->setPrompt('— vyber quest —')
            ->setRequired('Vyber cílový quest.');

        $form->addText('title', 'Popisek cesty tam');
        $form->addCheckbox('enable_reverse', 'Povolit cestu zpět?')
            ->setDefaultValue(true);
        $form->addText('title_back', 'Popisek cesty zpět');

        $form->addSubmit('save', 'Přidat hranu');

        $form->onSuccess[] = function (Form $form, array $values) use ($dungeonID, $questID): void {
            $this->db->table('edges')->insert([
                'dungeon_id'     => $dungeonID,
                'begin_id'       => $questID,
                'end_id'         => $values['end_id'],
                'enable_reverse' => $values['enable_reverse'] ? 1 : 0,
                'title'          => $values['title'] ?: null,
                'title_back'     => $values['title_back'] ?: null,
            ]);

            $this->flashMessage('Hrana byla přidána.', 'success');
            $this->redirect('this');
        };

        return $form;
    }


    /**
     * Formulář pro vytvoření nového questu.
     */
    protected function createComponentNewQuestForm(): Form
    {
        $form = new Form;

        $form->addText('name', 'Název')
            ->setRequired('Zadej název questu.');

        $form->addTextArea('description', 'Popis');
        $form->addText('result', 'Správný výsledek');
        $form->addText('image', 'Obrázek (soubor / název)');
        $form->addText('link', 'Odkaz');
        $form->addTextArea('latex', 'LaTeX / zadání');

        // checkbox pro obousměrnost hrany
        $form->addCheckbox('enable_reverse', 'Hrana obousměrná')
            ->setDefaultValue(true);

        $form->addSubmit('save', 'Vytvořit quest');

        $form->onSuccess[] = function (Form $form, ArrayHash $values): void {
            $dungeonID = (int) $this->getParameter('dungeonID');
            $beginQuestID = $this->getParameter('beginQuestID');
            $beginQuestID = $beginQuestID !== null ? (int) $beginQuestID : null;

            $dungeon = $this->db->table('dungeons')->get($dungeonID);
            if (!$dungeon) {
                $this->error('Dungeon nenalezen.');
            }

            // 1) vytvoříme nový quest
            $quest = $this->db->table('quests')->insert([
                'name'        => $values->name,
                'description' => $values->description,
                'result'      => $values->result,
                'image'       => $values->image,
                'link'        => $values->link,
                'latex'       => $values->latex,
            ]);

            // 2) pokud jsme přišli z konkrétního questu, vytvoříme hranu
            if ($beginQuestID !== null) {
                $this->db->table('edges')->insert([
                    'dungeon_id'     => $dungeonID,
                    'begin_id'       => $beginQuestID,
                    'end_id'         => $quest->id,
                    'enable_reverse' => $values->enable_reverse ? 1 : 0,
                    'title'          => null,
                    'title_back'     => null,
                ]);
            }

            // volitelně: když dungeon nemá startQuestId, nastavíme ho na tento
            if ($dungeon->startQuestId === null) {
                $dungeon->update(['startQuestId' => $quest->id]);
            }

            $this->flashMessage('Nový quest byl vytvořen.', 'success');

            // po vytvoření skočíme rovnou na detail nového questu
            $this->redirect('quest', [
                'dungeonID' => $dungeonID,
                'questID'   => $quest->id,
            ]);
        };

        return $form;
    }
    /**
     * Formulář pro vytvoření nového dungeonu.
     */
    protected function createComponentDungeonForm(): Form
    {
        $form = new Form;

        $form->addText('name', 'Název jeskyně')
            ->setRequired('Zadej název jeskyně.');

        $form->addTextArea('description', 'Popis jeskyně');

        $form->addInteger('level', 'Výchozí obtížnost')
            ->setDefaultValue(5)
            ->addRule($form::RANGE, 'Obtížnost musí být mezi 1 a 10.', [1, 10]);

        $form->addPassword('password', 'Heslo (volitelné)')
            ->setNullable(); // pokud používáš Nette 3.2+, jinak ošetříme ručně

        $form->addSubmit('save', 'Vytvořit jeskyni');

        $form->onSuccess[] = function (Form $form, ArrayHash $values): void {
            // TODO: pokud zavedeš uživatele, můžeš sem dát $this->getUser()->getId()
            $authorId = 0;


            $dungeon = $this->db->table('dungeons')->insert([
                'name'        => $values->name,
                'description' => $values->description,
                'level'       => $values->level,
                'password'    => $values->password !== '' ? $values->password : null,
                'author'      => $authorId,
            ]);

            // 🔥 automaticky vytvoříme startovní quest
            $startQuest = $this->db->table('quests')->insert([
                'name' => 'Start',
                'description' => 'Úvodní quest této jeskyně.',
            ]);

            $dungeon->update([
                'startQuestId' => $startQuest->id,
            ]);
            $this->flashMessage('Nová jeskyně byla vytvořena.', 'success');

            // po vytvoření skočíme do editoru dané jeskyně
            $this->redirect('Editor:default', [
                'dungeonID' => $dungeon->id,
            ]);
        };

        return $form;
    }
    public function handleDeleteQuest(int $questId): void
    {
        // 1) smazat hrany
        $this->db->table('edges')->where('from_quest', $questId)->delete();
        $this->db->table('edges')->where('to_quest', $questId)->delete();

        // 2) smazat samotný quest
        $this->db->table('quests')->where('id', $questId)->delete();

        $this->flashMessage('Quest byl smazán včetně všech jeho hran.', 'success');
        $this->redirect('Homepage:');
    }
    public function handleRemoveQuestFromDungeon(int $questId, int $dungeonId): void
    {
        // najdeme všechny questy v této jeskyni
        $questsInDungeon = $this->db->table('quests')
            ->where('dungeon_id', $dungeonId)
            ->fetchPairs('id');

        // smažeme hrany, které spojují tento quest s ostatními uvnitř stejné jeskyně
        $this->db->table('edges')
            ->where('from_quest', $questId)
            ->where('to_quest', array_keys($questsInDungeon))
            ->delete();

        $this->db->table('edges')
            ->where('to_quest', $questId)
            ->where('from_quest', array_keys($questsInDungeon))
            ->delete();

        $this->flashMessage('Quest byl odebrán z této jeskyně, ale zůstal v databázi.', 'info');
        $this->redirect('Editor:default', ['dungeonID' => $dungeonId]);
    }

}
