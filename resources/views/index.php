<?php
/** @see \Barryvdh\TranslationManager\Controller::getIndex() */
/** @var array $translations */
/** @var string[] $groups */
/** @var string[] $locales */
/** @var string|null $group */
/** @var int $numTranslations */
/** @var int $numChanged */
/** @var string|null $editUrl */
/** @var bool $deleteEnabled */

use Barryvdh\TranslationManager\Controller;

$url = fn (string $method, array $parameters = []): string => e(action([Controller::class, $method], $parameters));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Translation Manager</title>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css"
          integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX"
          crossorigin="anonymous">
    <style>
        .translation { min-width: 3rem; white-space: pre-wrap; overflow-wrap: anywhere; text-align: start; }
        .translation.status-1 { font-weight: bold; }
        .translation:empty::before { content: "Empty"; font-style: italic; color: var(--bs-secondary-color); }
        .translations thead th { position: sticky; top: 0; background: var(--bs-body-bg); z-index: 1; }
    </style>
</head>
<body>
<nav class="navbar bg-dark mb-3" data-bs-theme="dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?= $url('getIndex') ?>">Translation Manager</a>
    </div>
</nav>

<main class="container-fluid pb-4">
    <p>Warning: translations are not visible until they are exported back to the language files, using the
        <code>php artisan translations:export</code> command or the publish button.</p>

    <?php if (isset($errors) && $errors->any()) : ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach ($errors->all() as $error) : ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div id="alert-success" class="alert alert-success d-none" role="status"></div>
    <div id="alert-error" class="alert alert-danger d-none" role="alert"></div>

    <?php if ($group === null) : ?>
        <form class="row g-2 mb-3" method="POST" action="<?= $url('postImport') ?>" data-ajax
              data-success="Done importing, processed :count items!" data-reload>
            <?= csrf_field() ?>
            <div class="col-sm-4 col-lg-3">
                <select name="replace" class="form-select" aria-label="Import mode">
                    <option value="0">Append new translations</option>
                    <option value="1">Replace existing translations</option>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-success" data-busy="Importing...">Import groups</button>
            </div>
        </form>
        <form class="mb-3" method="POST" action="<?= $url('postFind') ?>" data-ajax
              data-confirm="Are you sure you want to scan your app folder? All found translation keys will be added to the database."
              data-success="Done searching, found :count translation keys!" data-reload>
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-info" data-busy="Searching...">Find translations in files</button>
        </form>
    <?php else : ?>
        <form class="d-flex gap-2 mb-3" method="POST" action="<?= $url('postPublish', [$group]) ?>" data-ajax
              data-confirm="Are you sure you want to publish the translation group '<?= e($group) ?>'? This will overwrite existing language files."
              data-success="Done publishing the translations for group '<?= e($group) ?>'!">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-info" data-busy="Publishing...">Publish translations</button>
            <a href="<?= $url('getIndex') ?>" class="btn btn-outline-secondary">Back</a>
        </form>
    <?php endif; ?>

    <form method="POST" action="<?= $url('postAddGroup') ?>">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label" for="group">Choose a group to display its translations. If no groups are visible,
                make sure you have run the migrations and imported the translations.</label>
            <select id="group" class="form-select" data-index-url="<?= $url('getIndex') ?>" data-view-url="<?= $url('getView') ?>">
                <?php foreach ($groups as $value => $label) : ?>
                    <option value="<?= e($value) ?>"<?= (string) $value === (string) $group ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label" for="new-group">Enter a new group name to start editing translations in that group</label>
            <input type="text" class="form-control" id="new-group" name="new-group">
        </div>
        <button type="submit" class="btn btn-outline-secondary mb-3">Add and edit keys</button>
    </form>

    <?php if ($group !== null) : ?>
        <form method="POST" action="<?= $url('postAdd', [$group]) ?>">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label" for="keys">Add new keys to this group</label>
                <textarea class="form-control" id="keys" name="keys" rows="3" required
                          placeholder="Add 1 key per line, without the group prefix"></textarea>
            </div>
            <button type="submit" class="btn btn-primary mb-3">Add keys</button>
        </form>

        <button type="button" class="btn btn-outline-secondary" id="show-auto-translate">Use Auto Translate</button>
        <form class="d-none" id="auto-translate" method="POST" action="<?= $url('postTranslateMissing') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="file" value="<?= e($group) ?>">
            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label class="form-label" for="base-locale">Base locale for auto translations</label>
                        <select name="base-locale" id="base-locale" class="form-select">
                            <?php foreach ($locales as $locale) : ?>
                                <option value="<?= e($locale) ?>"><?= e($locale) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new-locale">Target locale</label>
                        <input type="text" name="new-locale" id="new-locale" class="form-control" required
                               placeholder="Enter target locale key">
                    </div>
                    <p class="form-text">Auto translation requires the
                        <code>tanmuhittin/laravel-google-translate</code> package. To use the Google Translate API,
                        add your API key to <code>config/laravel_google_translate.php</code>.</p>
                    <button type="submit" class="btn btn-outline-secondary">Auto translate missing translations</button>
                </div>
            </div>
        </form>

        <hr>
        <h4>Total: <?= (int) $numTranslations ?>, changed: <?= (int) $numChanged ?></h4>
        <table class="table translations" data-edit-url="<?= e($editUrl) ?>">
            <thead>
            <tr>
                <th scope="col" style="width: 15%">Key</th>
                <?php foreach ($locales as $locale) : ?>
                    <th scope="col"><?= e($locale) ?></th>
                <?php endforeach; ?>
                <?php if ($deleteEnabled) : ?>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($translations as $key => $translation) : ?>
                <tr>
                    <th scope="row" class="fw-normal text-break"><?= e($key) ?></th>
                    <?php foreach ($locales as $locale) : ?>
                        <?php $t = $translation[$locale] ?? null; ?>
                        <td><button type="button" class="translation btn btn-link p-0 status-<?= $t ? (int) $t->status : 0 ?>"
                                    data-locale="<?= e($locale) ?>" data-name="<?= e($locale.'|'.$key) ?>"
                                    title="Edit translation"><?= e($t?->value) ?></button></td>
                    <?php endforeach; ?>
                    <?php if ($deleteEnabled) : ?>
                        <td class="text-end">
                            <button type="button" class="delete-key btn btn-sm btn-outline-danger"
                                    data-url="<?= $url('postDelete', [$group, '-']) ?>" data-key="<?= e($key) ?>"
                                    data-confirm="Are you sure you want to delete the translations for '<?= e($key) ?>'?">Delete</button>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <h5 class="mt-3">Supported locales</h5>
        <p>Current supported locales:</p>
        <form method="POST" action="<?= $url('postRemoveLocale') ?>"
              data-confirm="Are you sure you want to remove this locale and all of its translations?">
            <?= csrf_field() ?>
            <ul class="list-unstyled">
                <?php foreach ($locales as $locale) : ?>
                    <li class="mb-2">
                        <button type="submit" name="remove-locale[<?= e($locale) ?>]" value="1"
                                class="btn btn-danger btn-sm me-1" aria-label="Remove locale <?= e($locale) ?>">&times;</button>
                        <?= e($locale) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </form>
        <form class="mb-4" method="POST" action="<?= $url('postAddLocale') ?>">
            <?= csrf_field() ?>
            <label class="form-label" for="add-locale">Enter new locale key</label>
            <div class="row g-2">
                <div class="col-sm-4 col-lg-3">
                    <input type="text" name="new-locale" id="add-locale" class="form-control" required>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary">Add new locale</button>
                </div>
            </div>
        </form>

        <h5>Export all translations</h5>
        <form method="POST" action="<?= $url('postPublish', ['*']) ?>" data-ajax
              data-confirm="Are you sure you want to publish all translation groups? This will overwrite existing language files."
              data-success="Done publishing the translations for all groups!">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" data-busy="Publishing...">Publish all</button>
        </form>
    <?php endif; ?>
</main>

<script>
(() => {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const successBox = document.getElementById('alert-success');
    const errorBox = document.getElementById('alert-error');

    const showMessage = (box, message) => {
        successBox.classList.add('d-none');
        errorBox.classList.add('d-none');
        box.textContent = message;
        box.classList.remove('d-none');
        box.scrollIntoView({block: 'nearest'});
    };

    const post = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body,
        });
        const data = await response.json().catch(() => null);

        if (!response.ok || data?.status !== 'ok') {
            throw new Error(data?.message || `Request failed (HTTP ${response.status}).`);
        }

        return data;
    };

    document.querySelectorAll('form[data-confirm]:not([data-ajax])').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('form[data-ajax]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                return;
            }

            const button = form.querySelector('[type="submit"]');
            const label = button.textContent;
            button.disabled = true;
            button.textContent = button.dataset.busy;

            try {
                const data = await post(form.action, new FormData(form));
                showMessage(successBox, form.dataset.success.replace(':count', data.counter));

                if ('reload' in form.dataset) {
                    setTimeout(() => window.location.reload(), 1500);
                }
            } catch (error) {
                showMessage(errorBox, error.message);
            } finally {
                button.disabled = false;
                button.textContent = label;
            }
        });
    });

    const groupSelect = document.getElementById('group');
    groupSelect.addEventListener('change', () => {
        const group = groupSelect.value;
        window.location.href = group
            ? `${groupSelect.dataset.viewUrl}/${group.split('/').map(encodeURIComponent).join('/')}`
            : groupSelect.dataset.indexUrl;
    });

    const autoTranslateButton = document.getElementById('show-auto-translate');
    autoTranslateButton?.addEventListener('click', () => {
        document.getElementById('auto-translate').classList.remove('d-none');
        autoTranslateButton.classList.add('d-none');
    });

    const baseLocale = document.getElementById('base-locale');
    if (baseLocale) {
        const saved = window.localStorage.getItem('translation-manager.base-locale');

        if ([...baseLocale.options].some((option) => option.value === saved)) {
            baseLocale.value = saved;
        }

        baseLocale.addEventListener('change', () => {
            window.localStorage.setItem('translation-manager.base-locale', baseLocale.value);
        });
    }

    const table = document.querySelector('table.translations');
    if (!table) {
        return;
    }

    let editor = null;

    const closeEditor = () => {
        if (editor) {
            editor.form.remove();
            editor.cell.classList.remove('d-none');
            editor = null;
        }
    };

    // After saving, continue with the same locale on the next row.
    const openNext = (cell) => {
        const next = [...(cell.closest('tr').nextElementSibling?.querySelectorAll('.translation') ?? [])]
            .find((candidate) => candidate.dataset.locale === cell.dataset.locale);

        if (next) {
            openEditor(next);
        }
    };

    const openEditor = (cell) => {
        closeEditor();

        const form = document.createElement('form');
        const textarea = document.createElement('textarea');
        textarea.className = 'form-control mb-1';
        textarea.rows = 3;
        textarea.value = cell.textContent;
        textarea.setAttribute('aria-label', 'Enter translation');

        const save = document.createElement('button');
        save.type = 'submit';
        save.className = 'btn btn-primary btn-sm me-1';
        save.textContent = 'Save';

        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn btn-outline-secondary btn-sm';
        cancel.textContent = 'Cancel';
        cancel.addEventListener('click', closeEditor);

        textarea.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeEditor();
            } else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (textarea.value === cell.textContent) {
                closeEditor();
                openNext(cell);
                return;
            }

            save.disabled = true;

            try {
                const value = textarea.value;
                await post(table.dataset.editUrl, new URLSearchParams({name: cell.dataset.name, value}));
                cell.textContent = value.trim();
                cell.classList.replace('status-0', 'status-1');
                closeEditor();
                openNext(cell);
            } catch (error) {
                save.disabled = false;
                showMessage(errorBox, error.message);
            }
        });

        form.append(textarea, save, cancel);
        cell.classList.add('d-none');
        cell.after(form);
        editor = {form, cell};
        textarea.focus();
    };

    table.addEventListener('click', async (event) => {
        const cell = event.target.closest('.translation');

        if (cell) {
            openEditor(cell);
            return;
        }

        const button = event.target.closest('.delete-key');

        if (!button || !window.confirm(button.dataset.confirm)) {
            return;
        }

        try {
            await post(button.dataset.url, new URLSearchParams({key: button.dataset.key}));
            closeEditor();
            button.closest('tr').remove();
        } catch (error) {
            showMessage(errorBox, error.message);
        }
    });
})();
</script>
</body>
</html>
