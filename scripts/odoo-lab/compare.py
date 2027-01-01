# Lays the answers of the simulator beside those recorded from the real server: `compare.py <recorded page> <answers of the simulator>`. Ids are left out of it.
import json
import pathlib
import re
import sys


# Where the two differ on purpose, and why.
EXPLAINED = {
    'Two orders at the same moment, each for all that is left of one product': 'the simulator answers one call after another here; a test asks for the same moment with `confirmTogether`',
    'Selling 15 more than there is: confirmed all the same, and the delivery': 'what the two orders of the same moment left on the shelf',
    'Two at once through `load` with one external id': 'one call after another here',
    'An order by `write_date, id` is taken: the first two': 'other ids, made at other times',
    'Is there `stock.valuation.layer`': 'the simulator has no layers for the goods it starts with',
    'What a refusal for a missing right looks like': 'the simulator does not name the groups that would be allowed',
    'An invoice whose tax is of the other company': 'the same refusal without the name of the field in front',
}


def answers(page):
    found, topic, seen = [], '', {}
    for line in pathlib.Path(page).read_text().splitlines():
        if line.startswith('### '):
            topic = line[4:]
        match = re.match(r'^\| (.*?) \| `(.*)` \|$', line)
        if match:
            key = (topic, match[1])
            seen[key] = seen.get(key, 0) + 1
            found.append(((*key, seen[key]), match[2]))
    return dict(found)


def same_order(text):
    try:
        value = json.loads(text)
    except ValueError:
        return text
    if isinstance(value, dict) and str(value.get('type', '')).startswith('ir.actions'):
        # Which form is opened, and how, is for a screen.
        value = {name: inside for name, inside in value.items() if name not in ('views', 'view_id', 'target', 'view_mode') and not (name == 'res_id' and not inside)}
    if isinstance(value, dict) and isinstance(value.get('property_valuation'), dict):
        value = [key for key, _ in value['property_valuation']['selection']]
    return json.dumps(value, sort_keys=True, ensure_ascii=False)


def without_ids(text):
    text = same_order(text)
    text = re.sub(r'^(200 (?:application/json )?)\[?\d{2,}\]?$', r'\1#', text)
    text = re.sub(r'This operation is allowed for the following groups:.*?(?=Contact your)', '', text)
    text = re.sub(r'("(?:id|line|res_id|[a-z_]*_id)": )\d+', r'\1#', text)
    text = re.sub(r'("[a-z_]+_ids": )\[[\d, ]+\]', r'\1[#]', text)
    text = re.sub(r'\[\d+, "', '[#, "', text)
    text = re.sub(r'(\(Record: [a-z.]+\()\d+|User: \d+|uid": \d+|ids": \[[\d, ]+\]', '#', text)
    text = re.sub(r'(?<=")\d{4}-\d\d-\d\d \d\d:\d\d:\d\d', 'a moment', text)
    return re.sub(r'\b(id=)\d+', r'\1#', text)


real, ours = answers(sys.argv[1]), answers(sys.argv[2])
different = [(key, real.get(key, '(not asked)'), ours.get(key, '(no answer)')) for key in {**real, **ours} if without_ids(real.get(key, '(not asked)')) != without_ids(ours.get(key, '(no answer)'))]
surprises = [one for one in different if one[0][1] not in EXPLAINED]
for (topic, question, _), said, answered in surprises:
    print(f'\n{topic} · {question}\n  real      {said}\n  simulator {answered}')
print(f'{len(real) - sum(1 for key, *_ in different if key in real)} of {len(real)} answers are the same.')
for (_, question, _), *_ in different:
    if question in EXPLAINED:
        print(f'- {question}: {EXPLAINED[question]}.')
sys.exit(1 if surprises else 0)
