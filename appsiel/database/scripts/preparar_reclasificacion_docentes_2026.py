"""Genera un plan local; requiere snapshot de lectura de producción. No escribe en BD."""
import json,re,collections,hashlib,itertools,sys
from decimal import Decimal as D
from pathlib import Path
P=Path(sys.argv[1])
company_context=json.loads((P/'terceros.json').read_text());assert len(company_context['empresa'])==1;company_third=company_context['empresa'][0]['tercero_id']
j=json.loads((P/'antes.json').read_text());ac={r['id']:r for r in j['cuentas']};codes={r['codigo']:r for r in j['cuentas']};ct={r['id']:r for r in j['contratos']};cs={r['id']:r for r in j['conceptos']}
eq={}
for g in [0,1]:
 for r in j['equivalencias']:
  if r['nom_grupo_empleado_id']==g:
   assert r['nom_concepto_id'] not in eq or g==1
   eq[r['nom_concepto_id']]=r
assert len(eq)==165
base={'510506':'61600501','510515':'61600503','510527':'61600502','510530':'61600504','510533':'61600505','510536':'61600506','510539':'61600507','510545':'61609504','519595':'61600518'}
override={'004':'61609509','050':'61600516','051':'61600516','052':'61600516','053':'61600516','054':'61600516','024':'61600517','059':'61600504','063':'61600501','096':'61600501','161':'61600517'}
def destination(e):
 code=ac[e['contab_cuenta_id']]['codigo']
 if not code.startswith('5'):return code
 return override.get(cs[e['nom_concepto_id']]['abreviatura'],base[code])
new_eq=[]
for cid,e in sorted(eq.items()):
 row={k:v for k,v in e.items() if k not in ['id','created_at','updated_at','contab_cuenta_id']};row['nom_grupo_empleado_id']=2
 if row['core_tercero_id']==0:
  assert row['tercero_movimiento'] in ['empleado','entidad_relacionada']
  row['core_tercero_id']=company_third
 row['cuenta_codigo']=destination(e);row['source_equivalencia_id']=e['id'];new_eq.append(row)
params=[]
for e in j['parametros']:
 assert e['grupo_empleado_id']==1
 row={k:v for k,v in e.items() if k not in ['id','created_at','updated_at','contab_cuenta_db_id','contab_cuenta_cr_id']};row['grupo_empleado_id']=2;row['cuenta_debito_codigo']=base[ac[e['contab_cuenta_db_id']]['codigo']];row['contab_cuenta_cr_id']=e['contab_cuenta_cr_id'];assert row['contab_cuenta_cr_id']>0;params.append(row)
key=lambda r:(r['core_empresa_id'],r['core_tipo_transaccion_id'],r['core_tipo_doc_app_id'],str(r['consecutivo']))
nh={key(r):r for r in j['nom_documentos']};bydoc=collections.defaultdict(list);bymonth=collections.defaultdict(list)
for r in j['registros']:
 bydoc[(r['nom_doc_encabezado_id'],r['core_tercero_id'])].append(r);bymonth[(r['fecha'][:7],r['core_tercero_id'])].append(r)
partygroups=collections.defaultdict(set)
for c in ct.values():partygroups[c['core_tercero_id']].add(c['grupo_empleado_id'])
ch={key(r):r for r in j['contab_documentos']};hids={r['id']:r for r in j['contab_documentos']};details={r['id']:r for r in j['contab_registros']}
proc={key(r) for r in j['procesos'] if r['proceso_contabilizado']=='provision_prestaciones_sociales'}
changes=[];skipped=[];issues=[];dchanges={}
for m in j['movimientos']:
 old=ac[m['contab_cuenta_id']]['codigo']
 if not old.startswith('5'):continue
 target=None;reason=None;contractids=[];evidence=[]
 if m['core_tipo_transaccion_id']==14:
  hd=nh.get(key(m));records=bydoc[(hd['id'],m['core_tercero_id'])] if hd else bymonth[(m['fecha'][:7],m['core_tercero_id'])]
  candidates=[r for r in records if r['nom_concepto_id'] in eq and eq[r['nom_concepto_id']]['contab_cuenta_id']==m['contab_cuenta_id'] and D(str(r['valor_devengo']))+D(str(r['valor_deduccion']))!=0]
  amount=D(str(m['valor_debito']))-D(str(m['valor_credito']))
  exact=[r for r in candidates if abs(D(str(r['valor_devengo']))+D(str(r['valor_deduccion']))-amount)<D('.02')]
  chosen=exact or candidates
  if not exact and len(candidates)<=16 and len({destination(eq[r['nom_concepto_id']]) for r in candidates})>1:
   solutions=[]
   for length in range(2,len(candidates)+1):
    for subset in itertools.combinations(candidates,length):
     if abs(sum((D(str(r['valor_devengo']))+D(str(r['valor_deduccion'])) for r in subset),D(0))-amount)<D('.02'):
      solutions.append(subset)
   if solutions:
    chosen=list({r['id']:r for ss in solutions for r in ss}.values())
  if chosen:
   groups={ct[r['nom_contrato_id']]['grupo_empleado_id'] for r in chosen}
   targets={destination(eq[r['nom_concepto_id']]) for r in chosen}
   if groups=={2} and len(targets)==1:
    target=next(iter(targets));reason=('nomina_documento' if hd else 'nomina_mismo_mes')+('_importe_exacto' if exact else '_cuenta_univoca');contractids=sorted({r['nom_contrato_id'] for r in chosen});evidence=sorted(r['id'] for r in chosen)
   elif 2 in groups:issues.append({'id':m['id'],'cuenta':old,'grupos':sorted(groups),'destinos':sorted(targets),'candidatos':[r['id'] for r in chosen]})
  elif partygroups[m['core_tercero_id']]=={2}:
   assert old in base
   target=base[old];reason='nomina_tercero_solo_contratos_docentes';contractids=sorted(c['id'] for c in ct.values() if c['core_tercero_id']==m['core_tercero_id'] and c['grupo_empleado_id']==2)
 elif key(m) in proc and old in ['510530','510533','510536','510539']:
  match=re.search(r'contrato\s+(\d+)',m['detalle_operacion'],re.I)
  if match:
   c=ct[int(match.group(1))];assert c['core_tercero_id']==m['core_tercero_id']
   if c['grupo_empleado_id']==2:target=base[old];reason='provision_contrato_explicito';contractids=[c['id']]
  elif 2 in partygroups[m['core_tercero_id']]:issues.append({'id':m['id'],'problema':'provision sin contrato explicito'})
 if target:
  assert target.startswith('6')
  change={'id':m['id'],'cuenta_anterior_id':m['contab_cuenta_id'],'cuenta_anterior':old,'cuenta_destino':target,'motivo':reason,'contratos':contractids,'registros_nomina':evidence};changes.append(change)
  det=details.get(m['id_registro_doc_tipo_transaccion'])
  if det and det['contab_doc_encabezado_id'] in hids and key(hids[det['contab_doc_encabezado_id']])==key(m):
   assert det['core_tercero_id']==m['core_tercero_id'] and det['contab_cuenta_id']==m['contab_cuenta_id']
   assert abs(D(str(det['valor_debito']))-D(str(m['valor_debito'])))<D('.001') and abs(D(str(det['valor_credito']))+D(str(m['valor_credito'])))<D('.001')
   assert det['id'] not in dchanges
   dchanges[det['id']]={'id':det['id'],'cuenta_anterior_id':det['contab_cuenta_id'],'cuenta_destino':target,'movimiento_id':m['id']}
  elif key(m) in ch:
   h=ch[key(m)];matching=[r for r in j['contab_registros'] if r['contab_doc_encabezado_id']==h['id'] and r['core_tercero_id']==m['core_tercero_id'] and r['contab_cuenta_id']==m['contab_cuenta_id'] and abs(D(str(r['valor_debito']))-D(str(m['valor_debito'])))<D('.001') and abs(D(str(r['valor_credito']))+D(str(m['valor_credito'])))<D('.001')]
   if matching:issues.append({'id':m['id'],'problema':'detalle sin referencia exacta','detalles':[r['id'] for r in matching]})
 else:
  skipped.append({'id':m['id'],'cuenta':old,'docente_tercero':2 in partygroups[m['core_tercero_id']],'transaccion':m['core_tipo_transaccion_id']})
newaccounts=[]
needed={r['cuenta_codigo'] for r in new_eq}|{r['cuenta_destino'] for r in changes}
for code in sorted(needed):
 if code not in codes:
  assert code=='61600518'
  row={k:v for k,v in codes['61600508'].items() if k not in ['id','created_at','updated_at','creado_por','modificado_por']};row['codigo']=code;row['descripcion']='OTROS COSTOS DE PERSONAL DOCENTE';newaccounts.append(row)
plan={'base':'u883985631_colegiobilingu','marca':'Reclasificacion docentes 2026 20261201','tercero_empresa_auxiliar':company_third,'fuente_sha256':hashlib.sha256((P/'antes.json').read_bytes()).hexdigest(),'cuentas_crear':newaccounts,'equivalencias_crear':new_eq,'parametros_crear':params,'movimientos_actualizar':changes,'detalles_actualizar':list(dchanges.values()),'incidencias':issues,'excluidos':skipped}
(P/'plan.json').write_text(json.dumps(plan,ensure_ascii=False,indent=2)+'\n')
ms={r['id']:r for r in j['movimientos']};summary=collections.defaultdict(lambda:[0,D(0)])
for c in changes:
 v=summary[(c['cuenta_anterior'],c['cuenta_destino'])];v[0]+=1;v[1]+=D(str(ms[c['id']]['valor_saldo']))
print('Creaciones: cuentas',len(newaccounts),'equivalencias',len(new_eq),'parametros',len(params),'Movimientos',len(changes),'detalles',len(dchanges));print('Mapeo e importes netos:',[(k,v[0],str(v[1])) for k,v in sorted(summary.items())]);print('Motivos',collections.Counter(r['motivo'] for r in changes));print('Incidencias',issues[:25],'; total',len(issues));print('Excluidos docente por transaccion',collections.Counter((r['cuenta'],r['transaccion']) for r in skipped if r['docente_tercero']))
