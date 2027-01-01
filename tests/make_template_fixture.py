"""Builds tests/fixtures/Q_article_template_filled.docx: a manuscript in the
journal's 2027 article template, with the placeholders filled in.

Usage: python3 tests/make_template_fixture.py Educative_Article_Template.docx
"""
import os
import sys

import docx

OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'fixtures', 'Q_article_template_filled.docx')
AUTHORS = {
    'First Author': 'Rina Kusuma', 'Second Author': 'Lim Wei Ling', 'Third Author': 'Budi Santoso',
}
STATEMENTS = {
    'Author Contributions': 'R.K.: Conceptualization, Writing – original draft. [L.W.L.]: Formal analysis. B.S.: Supervision.',
    'Funding': 'This research received no external funding.',
    'Conflict of Interest': 'None: The authors declare that they have no conflicts of interest related to this article.',
    'Ethical Approval': 'This study was approved by the Research Ethics Committee, approval number 12/KEP/2026, dated 3 March 2026.',
    'Informed Consent': 'Written informed consent was obtained from all participants.',
    'Data Availability': 'The data are available from the corresponding author on reasonable request.',
    'Declaration of Generative AI Use': 'Not used: The authors did not use generative artificial intelligence.',
}


def set_text(p, text):
    runs = p.runs
    for r in runs[1:]:
        r._r.getparent().remove(r._r)
    runs[0].text = text
    runs[0].bold = runs[0].italic = None


d = docx.Document(sys.argv[1])
affiliations = iter(['Department of Primary Education, Universitas Negeri Surabaya, Surabaya, Indonesia',
                     'School of Education, National University of Singapore, Singapore, Singapore',
                     'Department of Primary Education, Universitas Riau, Pekanbaru, Indonesia'])
section, done, checklist = '', set(), False
for el in list(d.element.body):
    if el.tag.endswith('}sectPr'):
        continue
    p = docx.text.paragraph.Paragraph(el, d._body) if el.tag.endswith('}p') else None
    if p is not None and p.text.startswith('AUTHOR CHECKLIST'):
        checklist = True
    if checklist:
        el.getparent().remove(el)
        continue
    if p is None or not p.text.strip():
        continue
    style = p.style.name
    if style.startswith('Heading'):
        section = p.text.strip()
    elif style == 'EDU Title':
        set_text(p, 'Dance Movement Helps Fifth Graders Explain the Properties of Angles')
    elif style == 'EDU Author':
        for r in p.runs:
            for old, new in AUTHORS.items():
                r.text = r.text.replace(old, new)
    elif 'Department or Study Program' in p.text:
        text = next(affiliations)
        for r in p.runs:
            if 'Department' in r.text:
                r.text = ' ' + text
    elif 'name@university.edu' in p.text:
        set_text(p, '*Corresponding author: rina@unesa.ac.id')
    elif p.text.startswith('ORCID'):
        set_text(p, 'ORCID: 0000-0002-1825-0097 (Rina Kusuma); 0000-0001-5109-3700 (Lim Wei Ling)')
    elif p.text.startswith('Keywords'):
        set_text(p, 'Keywords: angles; dance; ethnomathematics; primary school')
    elif style == 'EDU Declaration':
        if section in STATEMENTS and section not in done:
            done.add(section)
            set_text(p, STATEMENTS[section])
        else:
            el.getparent().remove(el)
    elif style in ('EDU Body', 'EDU Abstract'):
        set_text(p, 'This study investigates how dance supports the learning of angles in primary school.')
assert done == set(STATEMENTS), set(STATEMENTS) - done
d.save(OUT)
