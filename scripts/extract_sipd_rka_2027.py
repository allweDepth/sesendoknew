from pathlib import Path
from decimal import Decimal
import json,re,sys
import pdfplumber

root=Path(sys.argv[1])
space=re.compile(r'\s+')
money_re=re.compile(r'^(?:Rp\.?\s*)?-?\d[\d.]*,\d\d$')
account_re=re.compile(r'^5\.\d\.\d{2}\.\d{2}\.\d{3}\.\d{5}$')
types=('Capaian Program','Masukan','Keluaran','Hasil')
def clean(v):
    return space.sub(' ',v or '').strip()
def amount(v):
    v=clean(v)
    if not money_re.fullmatch(v): raise ValueError(v)
    return Decimal(re.sub(r'^Rp\.?\s*','',v).replace('.','').replace(',','.'))
def target_parts(v):
    if re.match(r'^Rp',v): return str(amount(v)),'Rp'
    match=re.fullmatch(r'(-?\d+(?:[.,]\d+)?)\s*(.*)',v)
    if match: return match[1].replace(',','.'),match[2]
    return v,''

docs=[]
for path in sorted(root.glob('*.pdf')):
    details=[]; indicators={key:[] for key in types}; header={}; totals=[]; account=''; group=''; subgroup=''; fund=''
    with pdfplumber.open(path) as pdf:
        for page in pdf.pages:
            for table in page.extract_tables():
                if not table:continue
                if page.page_number==1:
                    for row in table:
                        for cell in row:
                            if cell and 'Alokasi 2027' in cell:
                                for label in ('Program','Kegiatan','Sub Kegiatan','Organisasi','Sumber Pendanaan','Lokasi','Waktu Pelaksanaan','Kelompok Sasaran','Alokasi 2026','Alokasi 2027','Alokasi 2028'):
                                    match=re.search(r'^'+label+r'\s*:[ \t]*([^\n]*(?:\n[^\n:]+)*?)(?=\n[^\n]+?\s*:|\nIndikator|$)',cell,re.M)
                                    if match:header[label]=clean(match[1])
                        if clean(row[0]) in types:
                            values=list(filter(None,map(clean,row[1:])))
                            if len(values) == 1: values.append('')
                            assert len(values)==2,(path.name,row)
                            target,unit=target_parts(values[1])
                            indicators[clean(row[0])].append(dict(tolok_ukur=values[0],target=target,satuan=unit,target_sumber=values[1]))
                head=next((i for i,r in enumerate(table) if clean(r[0])=='Kode Rekening'),None)
                if head is None:continue
                positions=[table[head+2].index(str(i)) for i in range(1,8)]
                for row in table[head+3:]:
                    code,desc,coef,unit,price,tax,total=(row[pos] for pos in positions)
                    code=clean(code)
                    text=clean(desc)
                    if account_re.fullmatch(code): account=code
                    if text.startswith('[ # ]'):
                        group,_,fund=text[5:].strip().partition('Sumber Dana :')
                        group=group.strip(); fund=fund.strip(); subgroup=''
                    elif text.startswith('[ - ]'): subgroup=text[5:].strip()
                    elif text=='Jumlah' or (code=='Jumlah' and money_re.fullmatch(clean(total))):totals.append(amount(total))
                    elif money_re.fullmatch(clean(price)) and money_re.fullmatch(clean(total)):
                        assert account and text and clean(coef),(path.name,code,text)
                        component,_,spec=re.split(r'(\bSpesifikasi\s*:\s*)',text,maxsplit=1) if re.search(r'\bSpesifikasi\s*:',text) else (text,'','')
                        factors=[]
                        for part in re.split(r'\s+[xX]\s+',clean(coef)):
                            match=re.fullmatch(r'(\d+(?:[.,]\d+)?)\s*(.*)',part)
                            assert match,(path.name,coef)
                            factors.append([match[1].replace(',','.'),match[2]])
                        volume=Decimal(1)
                        for factor,_ in factors:volume*=Decimal(factor)
                        details.append(dict(account=account,group=group,subgroup=subgroup,fund=fund,component=component.strip(),spec=spec,coefficient=clean(coef),factors=factors,unit=clean(unit),price=str(amount(price)),tax=clean(tax).rstrip('%').replace(',','.'),amount=str(amount(total)),volume=str(volume)))
        raw=pdf.pages[0].extract_text()
        if not header: raise ValueError((path,'missing header'))
        assert 'Tahun Anggaran 2027' in raw,path
    code=header['Sub Kegiatan'].split()[0]
    assert (code==path.name.split()[0] or path.name.startswith('X.XX.'+code[5:])) and header['Organisasi'].split()[0]=='1.03.0.00.0.00.01.0000',(path,code)
    total=amount(header['Alokasi 2027'])
    detail=sum((Decimal(x['amount']) for x in details),Decimal(0))
    if total!=detail or not all(indicators.values()):
        print('ISSUE',code,total,detail,len(details),{k:len(v) for k,v in indicators.items()},totals)
    if totals: assert all(x==total for x in totals),(code,totals,total)
    docs.append(dict(code=code,filename=path.name,header=header,indicators=indicators,details=details,total=str(total)))
assert len(docs)==len(set(d['code'] for d in docs))
Path(sys.argv[2]).write_text(json.dumps(docs,ensure_ascii=False,indent=2))
print(len(docs),sum(Decimal(d['total']) for d in docs),sum(len(d['details']) for d in docs),sum(not d['details'] for d in docs))
