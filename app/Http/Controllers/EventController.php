<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\Policy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class EventController extends Controller {
  const F = ['title','objective','audience','outcome_measure','budget_holder_id','event_date','start_time','end_time','duration','trainer','venue','venue_name','tier','refreshment','departments','addons','justification','total_cost'];
  const B = ['is_learning','company_wide','senior_guests','media_gov_guests','overnight','offsite','external_public','photo_filming','recurring'];
  function own($id, $r) { $e = DB::table('events')->find($id); abort_unless($e && $e->owner_id == $r->user()->id, 403, 'Only the Event Owner can do this'); return $e; }
  function data(Request $r): array { $d = $r->only(self::F); foreach (self::B as $b) $d[$b] = $r->boolean($b); return $d; }
  public function index(Request $r) { $u = $r->user();
    $q = DB::table('events as e')->join('users as o', 'o.id', '=', 'e.owner_id')->select('e.*', 'o.name as owner')->orderBy('event_date');
    if (!$u->hasAny(['dept_head','ld_manager','pc_director','csco','coo','ceo','finance'])) $q->where(fn ($w) => $w->where('e.owner_id', $u->id)->orWhere(fn ($x) => $x->where('status', 'Approved')->where(fn ($y) => $y->where('external_public', 0)->orWhere('comms_cleared', 1))));
    return view('events.index', ['events' => $q->get()]); }
  public function create() { return view('events.form', ['users' => User::orderBy('name')->get(['id', 'name'])]); }
  public function preview(Request $r) { return response()->json(Policy::evaluate($this->data($r))); }
  public function store(Request $r) {
    $r->validate(['title'=>'required','event_date'=>'required|date','objective'=>'required','audience'=>'required','outcome_measure'=>'required','budget_holder_id'=>'required|exists:users,id','duration'=>'required','trainer'=>'required','venue'=>'required','tier'=>'required']);
    $d = $this->data($r); $ev = Policy::evaluate($d);
    $id = DB::table('events')->insertGetId($d + ['owner_id'=>$r->user()->id,'level'=>$ev['level'],'flags'=>json_encode($ev['flags']),'off_hours'=>$ev['off_hours'],'created_at'=>now(),'updated_at'=>now()]);
    return redirect("/events/$id")->with('ok', "Saved as Level {$ev['level']}. Add quotes and files, then submit."); }
  public function show(Request $r, $id) { $e = DB::table('events')->find($id); abort_unless($e, 404);
    return view('events.show', ['e'=>$e,'ev'=>Policy::evaluate((array) $e),'approvals'=>DB::table('approvals')->where('event_id', $id)->orderBy('seq')->get(),'quotes'=>DB::table('quotes')->where('event_id', $id)->get(),
      'regs'=>DB::table('registrations as g')->leftJoin('users as u', 'u.id', '=', 'g.user_id')->where('event_id', $id)->select('g.*', 'u.name')->get(),'report'=>DB::table('reports')->where('event_id', $id)->first(),
      'mine'=>DB::table('registrations')->where('event_id', $id)->where('user_id', $r->user()->id)->first()]); }
  public function act(Request $r, $id, $action) { $u = $r->user(); $e = DB::table('events')->find($id); abort_unless($e, 404);
    switch ($action) {
      case 'quote': $this->own($id, $r); $r->validate(['vendor'=>'required','amount'=>'required|numeric','file'=>'required|file|max:10240']);
        DB::table('quotes')->insert(['event_id'=>$id,'vendor'=>$r->vendor,'amount'=>$r->amount,'file'=>$r->file('file')->store('quotes')]); break;
      case 'risk': $this->own($id, $r); $r->validate(['file'=>'required|file|max:10240']); DB::table('events')->where('id', $id)->update(['risk_file'=>$r->file('file')->store('risk')]); break;
      case 'submit': $this->own($id, $r); $ev = Policy::evaluate((array) $e); $n = DB::table('quotes')->where('event_id', $id)->count(); $block = [];
        if ($n < $ev['quotes']) $block[] = "Upload at least {$ev['quotes']} written quote(s); you have $n.";
        if (($e->level == 3 || $e->offsite || $e->overnight) && !$e->risk_file) $block[] = 'Upload the HSE risk assessment.';
        if ($ev['exception'] && !trim($r->exception_reason ?? '')) $block[] = 'Lead time not met: write an exception reason.';
        if ($block) return back()->withErrors($block);
        DB::table('approvals')->where('event_id', $id)->delete();
        foreach (Policy::chain((array) $e, $ev, $u->roles) as [$seq, $role, $kind, $why]) DB::table('approvals')->insert(['event_id'=>$id,'seq'=>$seq,'role'=>$role,'kind'=>$kind,'why'=>$why]);
        DB::table('events')->where('id', $id)->update(['status'=>'Pending','submitted_at'=>now(),'exception_reason'=>$r->exception_reason,'level'=>$ev['level'],'flags'=>json_encode($ev['flags'])]); Policy::activate($id); break;
      case 'escalate': $this->own($id, $r); DB::table('approvals')->where('event_id', $id)->where('status', 'Pending')->where('due_at', '<', now())->update(['escalated_at'=>now()]); break;
      case 'register': abort_unless($e->status === 'Approved' && (!$e->external_public || $e->comms_cleared), 403, 'Registration opens after approval' . ($e->external_public ? ' and Communications clearance' : ''));
        DB::table('registrations')->updateOrInsert(['event_id'=>$id,'user_id'=>$u->id], ['photo_optout'=>$r->boolean('photo_optout')]); break;
      case 'absence': abort_if(Policy::workingDays(now(), $e->event_date, Policy::holidays()) < 2, 422, 'Absence notice needs 2 working days.');
        DB::table('registrations')->where('event_id', $id)->where('user_id', $u->id)->update(['absence_notice_date'=>now()->toDateString()]); break;
      case 'attend': $this->own($id, $r); DB::table('registrations')->where('id', $r->reg)->update(['attended'=>$r->boolean('present')]); break;
      case 'report': $this->own($id, $r); abort_if($e->level > 1 && (!strlen($r->actual_cost) || !$r->outcome_measure), 422, 'Level 2/3 reports need actual cost and an outcome measure.');
        DB::table('reports')->updateOrInsert(['event_id'=>$id], $r->only('attendance','no_shows','feedback_summary','actual_cost','outcome_measure','outcome_result') + ['updated_at'=>now(),'created_at'=>now()]);
        DB::table('events')->where('id', $id)->update(['status'=>'Completed','cal_status'=>'Completed']); break;
      case 'delivery': abort_unless($u->hasAny(['ld_manager']), 403); DB::table('events')->where('id', $id)->update(['delivery_confirmed'=>1]); break;
      case 'comms': abort_unless($u->hasAny(['comms']), 403); DB::table('events')->where('id', $id)->update(['comms_cleared'=>1]); break;
      case 'cancel': $this->own($id, $r); DB::table('events')->where('id', $id)->update(['status'=>'Cancelled','cal_status'=>'Cancelled','cancel_cost'=>$r->cancel_cost ?: 0]); break;
    } return back()->with('ok', 'Done'); }
  public function calendar() { $ev = DB::table('events')->whereNotIn('status', ['Draft'])->orderBy('event_date')->orderBy('start_time')->get(); $clash = [];
    foreach ($ev as $i => $a) foreach ($ev->slice($i + 1) as $b) if ($a->event_date == $b->event_date && $a->venue_name && $a->venue_name == $b->venue_name && ($a->start_time ?? '') < ($b->end_time ?? '24') && ($b->start_time ?? '') < ($a->end_time ?? '24'))
      $clash[] = "{$a->title} and {$b->title} overlap at {$a->venue_name}. The first-approved event keeps the slot; L&D tells the later owner within 2 working days.";
    return view('calendar', compact('ev', 'clash')); }
  public function settings(Request $r) { foreach ($r->input('s', []) as $k => $v) DB::table('settings')->where('k', $k)->update(['v' => $v]); return back(); }
}
