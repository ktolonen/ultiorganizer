<?php

include_once __DIR__ . '/auth.php';
pluginRequireAdmin(__FILE__);
/*
<!--
[CLASSIFICATION]
category=database
type=updater
format=any
security=superadmin
customization=all

[DESCRIPTION]
title = "Playoff template designer"
description = "Create, edit and preview playoff bracket templates."
-->
*/
if (!isSuperAdmin()) {
    die(_('Insufficient user rights'));
}
require_once __DIR__ . '/../lib/pool.functions.php';

// Keep exported IDs within the capacity of uo_pool.playoff_template.
$templateIdMaxLength = 30;
$templateIdPattern = '[a-zA-Z0-9_\-]{1,' . $templateIdMaxLength . '}';

$error = '';
if (isset($_POST['layout'])) {
    try {
        if (!is_string($_POST['layout']) || strlen($_POST['layout']) > 2000000) {
            throw new InvalidArgumentException('Invalid bracket data.');
        }
        $layout = json_decode($_POST['layout'], true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($layout)) {
            throw new InvalidArgumentException('Invalid bracket data.');
        }
        RenderPlayoffTemplate($layout);
        $id = $_POST['template_id'] ?? '';
        if (!is_string($id) || !preg_match('/^' . $templateIdPattern . '$/D', $id)) {
            throw new InvalidArgumentException('Invalid template filename.');
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $id . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit();
    } catch (JsonException | InvalidArgumentException $exception) {
        $error = _('Invalid playoff template.');
    }
}
$templates = [];
foreach (array_unique(['default', CUSTOMIZATIONS]) as $customization) {
    foreach (glob(__DIR__ . '/../cust/' . $customization . '/layouts/*.json') ?: [] as $path) {
        $data = json_decode(file_get_contents($path), true);
        if (is_array($data)) {
            try {
                RenderPlayoffTemplate($data);
                $templates[basename($path, '.json')] = $data;
            } catch (InvalidArgumentException $exception) {
                error_log('Invalid playoff template ' . basename($path) . ': ' . $exception->getMessage());
            }
        }
    }
}
$labels = [
    'round' => _('Round'),
    'game' => _('Game'),
    'team' => _('Team'),
    'winner' => _('Winner'),
    'loser' => _('Loser'),
    'placement' => _('Placement'),
    'home' => _('Home team'),
    'away' => _('Away team'),
    'source' => _('Source'),
    'invalid' => _('Invalid playoff template.'),
    'confirm' => _('Discard unsaved changes?'),
];
ob_start();
?>
<style>
#playoff-designer {
  min-width: 0;
  color: var(--text);
  font-size: 0.875rem;
  line-height: 1.5;
}

#playoff-designer .pd-tools,
#playoff-designer .pd-inspector {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 0.75rem;
  margin: 0.75rem 0;
}

#playoff-designer .pd-tools label,
#playoff-designer .pd-inspector label {
  display: grid;
  gap: 0.2rem;
}

#playoff-designer input,
#playoff-designer button,
#playoff-designer select {
  box-sizing: border-box;
  max-width: 100%;
  min-height: 2.5rem;
  font: inherit;
}

#playoff-designer input[type="number"] {
  width: 5rem;
}

#playoff-designer input[type="file"] {
  max-width: 16rem;
}

#playoff-designer .pd-inspector {
  align-items: center;
  min-height: 4.5rem;
  padding: 0.65rem 0.8rem;
  border: 1px solid var(--border);
  border-radius: 0.5rem;
  background: var(--surface-muted);
}

#playoff-designer .pd-summary {
  flex: 1 1 12rem;
  align-self: start;
}

#playoff-designer .pd-summary span {
  display: block;
  color: var(--text-muted);
}

#playoff-designer .pd-scroll {
  overflow: auto;
  max-height: 65vh;
  border: 1px solid var(--border);
  border-radius: 0.5rem;
  background: var(--surface-muted);
}

#playoff-designer .pd-bracket {
  position: relative;
  display: flex;
  gap: 2.5rem;
  width: max-content;
  min-width: 100%;
  box-sizing: border-box;
  padding: 0.8rem;
}

#playoff-designer canvas {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

#playoff-designer .pd-stage {
  z-index: 1;
  display: flex;
  flex: 1 0 9.5rem;
  flex-direction: column;
  gap: 0.65rem;
  width: 9.5rem;
}

#playoff-designer .pd-stage h3 {
  margin: 0;
  color: var(--text-muted);
  font: inherit;
  font-weight: 700;
}

#playoff-designer .pd-card {
  display: grid;
  width: 100%;
  min-height: 5.5rem;
  padding: 0.35rem 0.6rem;
  border: 1px solid var(--border);
  border-radius: 0.4rem;
  background: var(--surface);
  color: var(--text);
  text-align: start;
  cursor: pointer;
}

#playoff-designer .pd-card[aria-pressed="true"] {
  outline: 2px solid var(--accent);
  outline-offset: -1px;
}

#playoff-designer .pd-card strong {
  color: var(--text);
}

@media (width <= 480px) {
  #playoff-designer .pd-summary {
    flex-basis: 100%;
  }
}

#playoff-designer .pd-finish {
  min-height: 2.65rem;
}

#pd-status:empty {
  display: none;
}
</style>
<div id="playoff-designer">
<h1><?php echo _('Playoff template designer'); ?></h1>
<div class="pd-tools">
<label><?php echo _('Template'); ?>
<select id="pd-template">
<?php foreach (array_keys($templates) as $id) { ?>
<option value="<?php echo utf8entities($id); ?>"><?php echo utf8entities($id); ?></option>
<?php } ?>
</select></label>
<button id="pd-load" type="button"><?php echo _('Load'); ?></button>
<label><?php echo _('Teams'); ?> <input id="pd-teams" type="number" min="2" max="128" value="8" /></label>
<button id="pd-new" type="button"><?php echo _('New template'); ?></button>
<label><?php echo _('Import JSON'); ?> <input id="pd-import" type="file" accept=".json,application/json" /></label>
</div>
<p><?php echo _('Select a game, BYE or placement to change its source. Choosing a source swaps it with the current assignment.'); ?></p>
<div class="pd-inspector" id="pd-inspector"></div>
<div class="pd-scroll" tabindex="0" aria-label="<?php echo _('Bracket'); ?>">
<div id="pd-bracket" class="pd-bracket"></div>
</div>
<form method="post" action="?view=plugins/playoff_designer" id="pd-download" class="pd-tools">
<button id="pd-undo" type="button"><?php echo _('Undo'); ?></button>
<label><?php echo _('Template filename'); ?>
<input id="pd-id" type="text" name="template_id" required="required"
    maxlength="<?php echo $templateIdMaxLength; ?>" pattern="<?php echo $templateIdPattern; ?>" /></label>
<input id="pd-data" name="layout" type="hidden" />
<button type="submit"><?php echo _('Download JSON'); ?></button>
</form>
<?php if ($error !== '') { ?><p role="alert"><?php echo utf8entities($error); ?></p><?php } ?>
<p id="pd-status" role="status"></p>
</div>
<script id="pd-config" type="application/json"><?php echo json_encode(['templates' => $templates, 'labels' => $labels], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<script>
(function () {
  'use strict';

  function element(id) { return document.getElementById('pd-' + id); }

  var config = JSON.parse(element('config').textContent);
  var labels = config.labels;
  var teams, rounds, moves, original, baseline, selected;
  var history = [];

  function sequence(count) {
    var result = [];
    for (var i = 1; i <= count; i++) {
      result.push(i);
    }
    return result;
  }

  function roundCount(count) {
    var remaining = count === 6 ? 4 : (count + 1) / 2;
    var result = 0;
    while (remaining >= 1) {
      result++;
      remaining /= 2;
    }
    return result;
  }

  function copyMoves(value) {
    return value.map(function (row) { return row.slice(); });
  }

  // Use the pool generator's winner/loser groups where they split into pairs.
  function standardMoves(count, stages, legacy) {
    var paired = count - count % 2;
    var offset = paired;
    return sequence(stages).map(function (stage) {
      var row = [];
      if (stage === stages) {
        return sequence(count);
      }
      var groupSize = offset;
      if (groupSize % 2 !== 0) {
        if (legacy) { return []; }
        groupSize = paired;
      }
      for (var start = 0; start < paired; start += groupSize) {
        var group = [];
        for (var i = start + 1; i <= Math.min(start + groupSize, paired); i++) {
          group.push(i);
        }
        row = row.concat(group.filter(function (n) { return n % 2; }), group.filter(function (n) { return n % 2 === 0; }));
      }
      offset /= 2;
      if (paired < count) {
        row.push(count);
      }
      return row;
    });
  }

  function validMoves(value, count, stages) {
    return Array.isArray(value) && (value.length === 0 || value.length === stages && value.every(function (row) {
      return Array.isArray(row) && row.length === count && row.slice().sort(function (a, b) {
        return a - b;
      }).every(function (n, i) {
        return n === i + 1;
      });
    }));
  }

  function load(layout, id) {
    if (!layout || layout.version !== 1 || !Number.isInteger(layout.teams) || layout.teams < 2 || layout.teams > 128 ||
        layout.rounds !== roundCount(layout.teams) || !validMoves(layout.moves, layout.teams, layout.rounds)) {
      return false;
    }
    var routing = layout.moves.length ? copyMoves(layout.moves) : standardMoves(layout.teams, layout.rounds, !!layout.rows);
    if (!validMoves(routing, layout.teams, layout.rounds)) {
      return false;
    }
    teams = layout.teams;
    rounds = layout.rounds;
    moves = routing;
    original = layout.rows ? layout : null;
    baseline = JSON.stringify(moves);
    selected = {stage: rounds === 1 ? 0 : 1, slot: 0};
    history = [];
    element('teams').value = teams;
    element('id').value = id;
    element('status').textContent = '';
    element('bracket').parentNode.scrollLeft = 0;
    element('bracket').parentNode.scrollTop = 0;
    render();
    return true;
  }

  function sourceName(stage, position) {
    if (stage === 0) {
      return labels.team + ' ' + position;
    }
    var round = labels.round + ' ' + stage;
    if (teams % 2 && position === teams) {
      return round + ' · BYE';
    }
    return round + ' · ' + (position % 2 ? labels.winner : labels.loser) + ' ' + Math.ceil(position / 2);
  }

  function inputs(stage, slot) {
    return stage === rounds || slot === teams - 1 ? [slot] : [slot, slot + 1];
  }

  function cardTitle(stage, slot) {
    if (stage === rounds) {
      return labels.placement + ' ' + (slot + 1);
    }
    return slot === teams - 1 ? 'BYE' : labels.game + ' ' + (slot / 2 + 1);
  }

  function append(parent, tag, content) {
    var node = document.createElement(tag);
    if (content !== undefined) {
      node.textContent = content;
    }
    parent.appendChild(node);
    return node;
  }

  function inspect() {
    var panel = element('inspector');
    panel.textContent = '';
    var stage = selected.stage;
    var slot = selected.slot;
    var summary = append(panel, 'div');
    summary.className = 'pd-summary';
    append(summary, 'strong', (stage === rounds ? '' : labels.round + ' ' + (stage + 1) + ' · ') + cardTitle(stage, slot));
    if (stage === 0 || rounds === 1) {
      append(summary, 'span', inputs(stage, slot).map(function (index) {
        return sourceName(stage, index + 1);
      }).join(' / '));
      return;
    }
    inputs(stage, slot).forEach(function (index, side) {
      var caption = stage === rounds || slot === teams - 1 ? labels.source : (side === 0 ? labels.home : labels.away);
      var label = append(panel, 'label', caption);
      var select = append(label, 'select');
      var row = moves[stage - 1];
      sequence(teams).forEach(function (position) {
        var option = append(select, 'option', sourceName(stage, position));
        option.value = position;
      });
      select.value = row[index];
      select.onchange = function () {
        var position = Number(select.value);
        var other = row.indexOf(position);
        history.push(copyMoves(moves));
        if (history.length > 50) { history.shift(); }
        row[other] = row[index];
        row[index] = position;
        render();
        panel.querySelectorAll('select')[side].focus();
      };
    });
  }

  function draw() {
    var bracket = element('bracket');
    var canvas = bracket.querySelector('canvas');
    if (!canvas) { return; }
    var bounds = bracket.getBoundingClientRect();
    var context = canvas.getContext('2d');
    if (!context) { return; }
    var ratio = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(8000000 / (bounds.width * bounds.height)));
    canvas.style.width = bounds.width + 'px';
    canvas.style.height = bounds.height + 'px';
    canvas.width = Math.ceil(bounds.width * ratio);
    canvas.height = Math.ceil(bounds.height * ratio);
    context.scale(ratio, ratio);
    var styles = getComputedStyle(bracket);
    var accent = styles.getPropertyValue('--accent').trim() || '#3f5f94';
    var muted = styles.getPropertyValue('--text-muted').trim() || '#666';
    moves.forEach(function (row, stage) {
      row.forEach(function (position, index) {
        var sourceSlot = Math.floor((position - 1) / 2) * 2;
        var destinationSlot = stage === rounds - 1 ? index : Math.floor(index / 2) * 2;
        var from = element('card-' + stage + '-' + sourceSlot).getBoundingClientRect();
        var to = element('card-' + (stage + 1) + '-' + destinationSlot).getBoundingClientRect();
        var active = selected.stage === stage && selected.slot === sourceSlot ||
          selected.stage === stage + 1 && selected.slot === destinationSlot;
        var x1 = from.right - bounds.left;
        var x2 = to.left - bounds.left;
        var y1 = from.top - bounds.top + from.height * (position % 2 ? 0.35 : 0.72);
        var y2 = to.top - bounds.top + to.height * (stage === rounds - 1 ? 0.5 : (index % 2 ? 0.72 : 0.35));
        var elbow = x1 + (x2 - x1) * (0.2 + 0.6 * position / teams);
        context.globalAlpha = active ? 1 : 0.3;
        context.strokeStyle = active ? accent : muted;
        context.lineWidth = active ? 2 : 1;
        context.setLineDash(position % 2 ? [] : [3, 3]);
        context.beginPath();
        context.moveTo(x1, y1);
        context.lineTo(elbow, y1);
        context.lineTo(elbow, y2);
        context.lineTo(x2, y2);
        context.stroke();
      });
    });
  }

  function render() {
    var bracket = element('bracket');
    var scroll = bracket.parentNode;
    var left = scroll.scrollLeft;
    var top = scroll.scrollTop;
    bracket.textContent = '';
    append(bracket, 'canvas').setAttribute('aria-hidden', 'true');
    sequence(rounds + 1).forEach(function (number) {
      var stage = number - 1;
      var column = append(bracket, 'section');
      column.className = 'pd-stage';
      append(column, 'h3', stage === rounds ? labels.placement : labels.round + ' ' + number);
      sequence(teams).forEach(function (position) {
        var slot = position - 1;
        if (stage < rounds && slot % 2) { return; }
        var card = append(column, 'button');
        card.type = 'button';
        card.id = 'pd-card-' + stage + '-' + slot;
        card.className = 'pd-card' + (stage === rounds ? ' pd-finish' : '');
        card.setAttribute('aria-pressed', selected.stage === stage && selected.slot === slot);
        append(card, 'strong', cardTitle(stage, slot));
        inputs(stage, slot).forEach(function (index) {
          append(card, 'span', sourceName(stage, stage === 0 ? index + 1 : moves[stage - 1][index]));
        });
        card.onclick = function () {
          selected = {stage: stage, slot: slot};
          bracket.querySelector('[aria-pressed="true"]').setAttribute('aria-pressed', 'false');
          card.setAttribute('aria-pressed', 'true');
          inspect();
          draw();
        };
      });
    });
    scroll.scrollLeft = left;
    scroll.scrollTop = top;
    element('undo').disabled = history.length === 0;
    inspect();
    draw();
  }

  // Compile the game assignments to the layout contract used by pool standings.
  function exportLayout() {
    if (original && JSON.stringify(moves) === baseline) { return original; }

    function cell(text, borders, strong) {
      return {text: text || '', borders: borders || [], bold: !!strong, center: !!strong};
    }

    function token(stage, index) {
      var position = stage === 0 ? index + 1 : moves[stage - 1][index];
      if (stage === 0) { return '[team ' + position + ']'; }
      return '[' + (position % 2 ? 'winner' : 'loser') + ' ' + stage + '/' + Math.ceil(position / 2) + ']';
    }

    var rows = [sequence(rounds + 1).map(function (n) {
      return cell(n <= rounds ? '[round ' + n + ']' : '[placement]', [], true);
    })];
    for (var slot = 0; slot < teams; slot += 2) {
      var group = [[], [], [], []];
      var bye = slot === teams - 1;
      for (var stage = 0; stage < rounds; stage++) {
        group[0].push(cell(token(stage, slot), ['bottom']));
        group[1].push(bye ? cell('BYE', [], true) : cell('[game ' + (stage + 1) + '/' + (slot / 2 + 1) + ']', ['right'], true));
        group[2].push(bye ? cell() : cell(token(stage, slot + 1), ['top']));
        group[3].push(cell());
      }
      var finish = moves[rounds - 1];
      group[0].push(cell('[placement ' + (finish.indexOf(slot + 1) + 1) + ']', ['bottom']));
      group[1].push(cell());
      group[2].push(bye ? cell() : cell('[placement ' + (finish.indexOf(slot + 2) + 1) + ']', ['bottom']));
      group[3].push(cell());
      rows = rows.concat(group);
    }
    return {version: 1, teams: teams, rounds: rounds, moves: moves, rows: rows};
  }

  function canReplace() {
    return JSON.stringify(moves) === baseline || window.confirm(labels.confirm);
  }

  element('load').onclick = function () {
    var id = element('template').value;
    if (!id || !canReplace()) { return; }
    if (!load(config.templates[id], id)) {
      element('status').textContent = labels.invalid;
    }
  };

  element('new').onclick = function () {
    var field = element('teams');
    if (!field.reportValidity() || !field.value || !canReplace()) { return; }
    var count = Number(field.value);
    var stages = roundCount(count);
    var id = count + '_teams_' + stages + '_rounds';
    var bundled = config.templates[id];
    var draft = {version: 1, teams: count, rounds: stages, moves: bundled ? bundled.moves : []};
    load(draft, id);
  };

  element('undo').onclick = function () {
    if (history.length) {
      moves = history.pop();
      render();
    }
  };

  element('import').onchange = function () {
    var file = this.files[0];
    this.value = '';
    if (!file || !canReplace()) { return; }
    if (file.size > 2000000) {
      element('status').textContent = labels.invalid;
      return;
    }
    var reader = new FileReader();
    reader.onload = function () {
      var layout;
      try {
        layout = JSON.parse(reader.result);
      } catch (error) {
        if (!(error instanceof SyntaxError)) { throw error; }
      }
      if (!layout || !Array.isArray(layout.rows) || !layout.rows.length || !load(layout, file.name.replace(/\.json$/i, ''))) {
        element('status').textContent = labels.invalid;
      }
    };
    reader.onerror = function () { element('status').textContent = labels.invalid; };
    reader.readAsText(file);
  };

  element('download').onsubmit = function () {
    element('data').value = JSON.stringify(exportLayout());
  };
  window.addEventListener('resize', draw);
  if (config.templates['4_teams_2_rounds']) {
    element('template').value = '4_teams_2_rounds';
    element('load').click();
  } else if (element('template').value) {
    element('load').click();
  }
  if (!moves) {
    element('new').click();
  }
}());
</script>
<?php
showPage(_('Playoff template designer'), ob_get_clean());
