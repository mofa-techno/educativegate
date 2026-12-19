import zipfile, sys
# Regenerates the sample manuscripts: python3 tests/make_fixtures.py tests/fixtures
from xml.sax.saxutils import escape
out = sys.argv[1]
W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape" xmlns:v="urn:schemas-microsoft-com:vml"'
def r(t, sup=False):
    rpr = '<w:rPr><w:vertAlign w:val="superscript"/></w:rPr>' if sup else ''
    return f'<w:r>{rpr}<w:t xml:space="preserve">{escape(t)}</w:t></w:r>'
BR = '<w:r><w:br/></w:r>'
def p(*runs, style=''):
    ppr = f'<w:pPr><w:pStyle w:val="{style}"/></w:pPr>' if style else ''
    return '<w:p>' + ppr + ''.join(x if x.startswith('<') else r(x) for x in runs) + '</w:p>'
def fnref(i): return f'<w:r><w:rPr><w:vertAlign w:val="superscript"/></w:rPr><w:footnoteReference w:id="{i}"/></w:r>'
TITLE = p('The Effect of Project-Based Learning on Students’ Critical Thinking in Rural Secondary Schools', style='Title')
ABS = p('Abstract: This study examines project-based learning in classrooms.')
BODY = p('Introduction') + p('Education research has long shown that teaching matters.')
def save(name, body, footnotes=None):
    doc = f'<?xml version="1.0" encoding="UTF-8"?><w:document {W}><w:body>{body}</w:body></w:document>'
    with zipfile.ZipFile(f'{out}/{name}.docx', 'w') as z:
        z.writestr('word/document.xml', doc)
        if footnotes:
            fx = ''.join(f'<w:footnote w:id="{i}"><w:p>{r(t)}</w:p></w:footnote>' for i, t in footnotes.items())
            z.writestr('word/footnotes.xml', f'<?xml version="1.0" encoding="UTF-8"?><w:footnotes {W}><w:footnote w:type="separator" w:id="-1"><w:p><w:r><w:separator/></w:r></w:p></w:footnote>{fx}</w:footnotes>')

# A: one paragraph with Shift+Enter, superscript runs, affiliation w/o country + email
save('A_shift_enter', TITLE + p('Ahmad Fauzi', r('1', True), ', Siti Aminah', r('1', True), ', John Lee', r('2*', True), BR,
     r('1', True), 'Universitas Negeri Padang, Indonesia', BR, r('2', True), 'Faculty of Education, Universiti Malaya, Kuala Lumpur', BR,
     '*Corresponding author: john.lee@um.edu.my') + ABS + BODY)
# B: author block inside a text box (mc:AlternateContent with VML fallback)
inner = p('Nguyen Thi Lan', r('1', True), ', Budi Santoso', r('2', True)) + p(r('1', True), 'Hanoi National University of Education, Hanoi, Vietnam') + p(r('2', True), 'Universitas Pendidikan Indonesia, Bandung, Indonesia')
tb = f'<w:r><mc:AlternateContent><mc:Choice Requires="wps"><w:drawing><wps:txbx><w:txbxContent>{inner}</w:txbxContent></wps:txbx></w:drawing></mc:Choice><mc:Fallback><w:pict><v:textbox><w:txbxContent>{inner}</w:txbxContent></v:textbox></w:pict></mc:Fallback></mc:AlternateContent></w:r>'
save('B_text_box', TITLE + '<w:p>' + tb + '</w:p>' + ABS + BODY)
# C: affiliations as footnotes on the names
save('C_footnotes', TITLE + p('Nur Hidayah', fnref(1), ', Somchai Prasert', fnref(2)) + ABS + BODY,
     {1: 'Universitas Pendidikan Indonesia, Bandung', 2: 'Faculty of Education, Prince of Songkla University, Hat Yai, Songkhla'})
# D: classic: many empty paragraphs, then name / affiliation / email paragraphs
save('D_many_blank_lines', p('EDUCATIVE: Jurnal Ilmiah Pendidikan') + p('Vol. 4 No. 2 (2026)') + TITLE + '<w:p/>' * 22
     + p('Rina Wulandari') + p('Universitas Negeri Malang, Indonesia') + p('rina@um.ac.id')
     + p('Ahmed Hassan') + p('Faculty of Education, Cairo University, Egypt') + p('ahmed@cu.edu.eg') + ABS + BODY)
# E: titles, degrees and unicode superscripts
save('E_titles_degrees', TITLE + p('Dr. Maria Santos, M.Ed.¹, Ahmad Rizal, M.Pd.²') + p('¹University of the Philippines, Quezon City')
     + p('²Universitas Negeri Malang, Indonesia') + ABS + BODY)
# F: no country in affiliation, only the e-mail domain
save('F_email_only', TITLE + p('Tran Van Minh') + p('Hanoi National University of Education') + p('minh@hnue.edu.vn')
     + p('Dewi Lestari') + p('Universitas Negeri Yogyakarta') + p('dewi@uny.ac.id') + ABS + BODY)
# G: table with name / affiliation cells
cell = lambda x: f'<w:tc>{x}</w:tc>'
tbl = '<w:tbl>' + ''.join('<w:tr>' + cell(p(n)) + cell(p(a)) + '</w:tr>' for n, a in [
    ('Kim Min-jun', 'Department of Education, Seoul National University, Republic of Korea'),
    ('Agus Salim', 'Universitas Negeri Surabaya, Indonesia')]) + '</w:tbl>'
save('G_table', TITLE + tbl + ABS + BODY)
