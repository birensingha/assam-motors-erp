@extends('layouts.erp')
@section('title','Fill / Edit Inspection · '.$card->job_no)
@section('topbar_title','Vehicle Inspection')
@section('content')
<style>
.am-ins-edit{max-width:1150px;margin:auto}.am-ins-edit .am-ins-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.am-ins-edit h1{font-size:20px;margin:0}.am-ins-edit p{font-size:12px;color:#526b80;margin:6px 0}.am-ins-edit table{width:100%;border-collapse:collapse;font-size:12px}.am-ins-edit th{background:#e9f1f8;color:#173e64;text-align:left;padding:8px}.am-ins-edit td{border-bottom:1px solid #e2e9ef;padding:5px;vertical-align:middle}.am-ins-edit input,.am-ins-edit select,.am-ins-edit textarea{width:100%;box-sizing:border-box;min-height:30px;font-size:12px}.am-ins-edit textarea{resize:vertical}.am-ins-edit .am-ins-protected{font-size:11px;color:#865a18}.am-ins-edit .am-ins-foot{display:flex;align-items:end;gap:10px;margin-top:12px;flex-wrap:wrap}.am-ins-edit .am-ins-foot label{flex:1;min-width:220px}.am-ins-edit .am-ins-foot .btn{white-space:nowrap}
</style>
<div class="am-ins-edit">
 <div class="am-ins-head"><div><h1>{{ $initial?'Fill':'Edit' }} Vehicle Inspection</h1><p>{{ $card->job_no }} · {{ $card->vehicle_reg_no }} · {{ strtoupper($card->status) }}</p></div>
 <a class="btn small" href="{{ route('erp.job-cards.show',$card->id) }}#am-optional-inspection">← Back to Job Card</a></div>
 <p>Inspection is optional. Saving this report does not reset Diagnosis, Technician Decision, Estimate, ROT or billing.</p>
 @if($errors->any())<div class="card" style="color:#9b2530">@foreach($errors->all() as $error)<p style="color:#9b2530">{{ $error }}</p>@endforeach</div>@endif
 <form method="post" action="{{ route('erp.job-cards.inspection-wip-save',$card->id) }}" class="card">
 @csrf
 <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
 @if($initial)
 <label>Actual Inspector *
 <select name="inspector_id" required>
 <option value="">Select actual inspecting staff</option>
 @foreach($staff as $person)
 @if(!$assignment || (int)$assignment->assigned_staff_id===(int)$person->id)
 <option value="{{ $person->id }}" @selected((int)old('inspector_id',$assignment->assigned_staff_id??0)===(int)$person->id)>{{ $person->staff_code }} — {{ $person->name }}</option>
 @endif
 @endforeach
 </select></label>
 @endif
 <p>Original Fair/Poor observations and registered defects are protected. Record repairs and re-inspection through <a href="{{ route('erp.job-cards.inspection-defects',$card->id) }}">Defect Management</a>.</p>
 <div style="overflow-x:auto"><table><thead><tr><th style="width:40px">#</th><th style="width:33%">Inspection Point</th><th style="width:145px">Condition</th><th>Remarks / Finding</th></tr></thead><tbody>
 @foreach($names as $i=>$name)
 @php($prior=$saved->get($name))
 @php($locked=isset($protected[$name]))
 <tr><td>{{ $i+1 }}</td><td><strong>{{ $name }}</strong><input type="hidden" name="items[{{ $i }}][item_name]" value="{{ $name }}"></td>
 <td>
 @if($locked)
 <input type="hidden" name="items[{{ $i }}][status]" value="{{ strtolower(trim((string)$prior['status'])) }}"><span>{{ strtoupper((string)$prior['status']) }}</span>
 @else
 <select name="items[{{ $i }}][status]" required><option value="">Select</option>@foreach(['good'=>'Good','fair'=>'Fair','poor'=>'Poor'] as $key=>$label)<option value="{{ $key }}" @selected(old('items.'.$i.'.status',strtolower((string)($prior['status']??'')))===$key)>{{ $label }}</option>@endforeach</select>
 @endif
 </td><td>
 @if($locked)
 <input type="hidden" name="items[{{ $i }}][remarks]" value="{{ $prior['remarks']??'' }}"><span>{{ $prior['remarks']??'' }}</span><div class="am-ins-protected">Original finding protected</div>
 @else
 <textarea name="items[{{ $i }}][remarks]" rows="1" maxlength="1000" placeholder="Observation (required for Fair/Poor)">{{ old('items.'.$i.'.remarks',$prior['remarks']??'') }}</textarea>
 @endif
 </td></tr>
 @endforeach
 </tbody></table></div>
 <div class="am-ins-foot"><label>Entry / Correction Reason *<input name="reason" required minlength="8" maxlength="500" value="{{ old('reason') }}" placeholder="Reason for recording or correcting inspection"></label><button class="btn primary" type="submit">Save Inspection Report</button></div>
 </form>
</div>
<script>
document.querySelectorAll('.am-ins-edit select[name$="[status]"]').forEach(s=>{const t=s.closest('tr').querySelector('textarea');const sync=()=>{if(t)t.required=['fair','poor'].includes(s.value)};s.addEventListener('change',sync);sync()});
</script>
@endsection
