<script>
  import { onMount } from 'svelte';
  import { get, post } from '../../lib/api.js';
  import { app, toast } from '../../lib/state.svelte.js';
  import { go } from '../../lib/router.svelte.js';
  import { ago, shortDate, weekdayText } from '../../lib/dates.js';
  import WeekdayPicker from '../../components/WeekdayPicker.svelte';
  import { saveCsv } from '../../lib/csv.js';

  let { id } = $props();
  let data = $state(null);
  let error = $state('');
  const blank = () => ({ name: '', plan_id: 0, start_date: app.today, description: '', weekdays: 127, pace: 'fit', is_open: 1 });
  const SHOW = [[1, '공개', '회원의 공동 통독 목록에 보이고 누구나 참여할 수 있습니다.'], [2, '비공개', '목록에는 보이지 않습니다. 가입 링크를 받은 사람과 관리자가 넣은 회원만 들어옵니다.'], [0, '마감', '새로 참여할 수 없습니다. 이미 들어온 회원은 계속 읽습니다.']];
  const showName = (v) => SHOW.find((x) => x[0] === Number(v))?.[1] ?? '공개';
  let form = $state(blank());
  const formPlan = $derived(data?.plans?.find((p) => p.id === form.plan_id));
  let view = $state('all');
  let sort = $state('name');

  async function load() {
    try {
      data = await get(id ? '/admin/group' : '/admin/groups', id ? { id } : undefined);
    } catch (e) { error = e.message; }
  }
  onMount(load);

  const members = $derived.by(() => {
    let list = [...(data?.members ?? [])];
    if (view === 'idle') list = list.filter((m) => m.idle_days === null || m.idle_days >= 7);
    const key = {
      name: (a, b) => a.name.localeCompare(b.name, 'ko'),
      affiliation: (a, b) => a.affiliation.localeCompare(b.affiliation, 'ko') || a.name.localeCompare(b.name, 'ko'),
      percent: (a, b) => b.percent - a.percent,
    }[sort];
    return list.sort(key);
  });
  // 회원 화면과 같게 소수 한 자리
  const average = $derived(data?.members?.length ? Math.round((data.members.reduce((n, m) => n + m.percent, 0) / data.members.length) * 10) / 10 : 0);
  const status = (m) =>
    m.finished ? ['완주', 'ok'] : m.idle_days === null ? ['아직 시작 전', 'wait'] : m.idle_days >= 7 ? [`${m.idle_days}일 멈춤`, 'late'] : m.behind ? [`${m.behind}일 밀림`, 'wait'] : ['일정대로', 'ok'];

  async function create(e) {
    e.preventDefault();
    try {
      await post('/admin/group', form);
      toast('공동 통독을 만들었습니다.');
      form = blank();
      await load();
    } catch (err) { toast(err.message); }
  }
  async function setShow(open) {
    try {
      await post('/admin/group', { id, name: data.group.name, description: data.group.description, is_open: Number(open) });
      await load();
    } catch (err) { toast(err.message); }
  }
  let deleting = $state(false);
  let busy = $state(false);
  async function remove(members) {
    busy = true;
    try {
      await post('/admin/group', { id, action: 'delete', members });
      toast('통독방을 지웠습니다.');
      go('#/admin/groups');
    } catch (err) { toast(err.message); } finally { busy = false; }
  }
  function download() {
    saveCsv(`${data.group.name}_${app.today}.csv`, [['이름', '소속', '진도(%)', '읽은 장', '연속(일)', '마지막 읽음', '상태'],
      ...members.map((m) => [m.name, m.affiliation, m.percent, m.done, m.streak, m.last_read ?? '', status(m)[0]])]);
  }
  // 회원 넣고 빼기, 가입 링크
  let adding = $state(false);
  let everyone = $state(null);
  let query = $state('');
  let picked = $state({});
  const link = $derived(`${location.origin}${location.pathname}#/join?g=${id}&k=${data?.group.code ?? ''}`);
  const inRoom = $derived(new Set((data?.members ?? []).map((m) => m.user_id)));
  const candidates = $derived(
    (everyone ?? []).filter((u) => u.status === 'active' && !inRoom.has(u.id)
      && `${u.name} ${u.username} ${u.group_name}`.toLowerCase().includes(query.trim().toLowerCase())),
  );
  const pickedIds = $derived(Object.keys(picked).filter((k) => picked[k]).map(Number));
  async function openAdd() {
    adding = !adding;
    if (adding && !everyone) {
      try { everyone = (await get('/admin/users')).users; } catch (e) { toast(e.message); }
    }
  }
  async function addMembers() {
    try {
      const r = await post('/admin/group/members', { id, add: pickedIds });
      toast(r.skipped.length ? `${r.added}명을 넣었습니다. 못 넣은 사람: ${r.skipped.join(', ')}` : `${r.added}명을 넣었습니다.`);
      picked = {};
      await load();
    } catch (err) { toast(err.message); }
  }
  async function removeMember(m) {
    if (!confirm(`${m.name} 님을 이 통독방에서 뺄까요? 읽은 기록은 그대로 남고, 다시 넣으면 이어집니다.`)) return;
    try {
      await post('/admin/group/members', { id, remove: [m.user_id] });
      await load();
    } catch (err) { toast(err.message); }
  }
  // 다른 통독방으로 옮기기
  let moveSel = $state({});
  let otherRooms = $state([]);
  let target = $state(0);
  const moveIds = $derived(Object.keys(moveSel).filter((k) => moveSel[k]).map(Number));
  onMount(async () => {
    if (!id) return;
    try {
      const all = await get('/admin/groups');
      plans = all.plans;
      otherRooms = all.groups.map((g) => ({ id: Number(g.id), name: g.name })).filter((g) => g.id !== Number(id));
    } catch { /* 옮기기와 통독표 바꾸기만 못 씀 */ }
  });
  async function moveMembers() {
    const room = otherRooms.find((g) => g.id === target);
    if (!room || !moveIds.length) return;
    if (!confirm(`${moveIds.length}명을 ‘${room.name}’으로 옮길까요? 읽은 기록은 그대로 이어집니다.`)) return;
    try {
      const r = await post('/admin/group/move', { from: Number(id), to: target, users: moveIds });
      toast(r.skipped.length ? `${r.moved}명을 옮겼습니다. 못 옮긴 사람: ${r.skipped.join(', ')}` : `${r.moved}명을 옮겼습니다.`);
      moveSel = {};
      await load();
    } catch (err) { toast(err.message); }
  }
  // 통독표 바꾸기
  let plans = $state([]);
  let newPlan = $state(0);
  async function changePlan() {
    const p = plans.find((x) => x.id === newPlan);
    if (!p || !confirm(`통독표를 ‘${data.group.plan_name}’에서 ‘${p.name}’(으)로 바꿀까요? 참여자 모두에게 바로 적용됩니다.`)) return;
    busy = true;
    try {
      await post('/admin/group', { id, action: 'plan', plan_id: newPlan });
      toast('통독표를 바꿨습니다.');
      newPlan = 0;
      await load();
    } catch (err) { toast(err.message); } finally { busy = false; }
  }
  async function copyLink() {
    try { await navigator.clipboard.writeText(link); toast('가입 링크를 복사했습니다.'); } catch { toast('링크를 길게 눌러 복사하세요.'); }
  }
  async function saveInfo(e) {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await post('/admin/group', { id, name: f.get('name'), description: f.get('description'), is_open: Number(data.group.is_open) });
      toast('방 이름과 안내를 저장했습니다.');
      await load();
    } catch (err) { toast(err.message); }
  }
  async function setGoal(e) {
    e.preventDefault();
    try {
      const goal = Number(new FormData(e.target).get('goal') || 0);
      await post('/admin/group', { id, name: data.group.name, description: data.group.description, is_open: Number(data.group.is_open), week_goal: goal });
      toast('주간 목표를 저장했습니다.');
      await load();
    } catch (err) { toast(err.message); }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else if id}
  <p><a href="#/admin/groups">‹ 공동 통독</a></p>
  <h2>{data.group.name}</h2>
  <p class="muted small">
    {data.group.plan_name} · {weekdayText(data.group.weekdays)} · {shortDate(data.group.start_date)}요일 시작 ·
    {data.today_day < 1 ? '시작 전' : `오늘 ${Math.min(data.today_day, data.days)}일차`}
  </p>
  <div class="kpis">
    <div class="card kpi"><span>참여</span><b>{data.members.length}명</b></div>
    <div class="card kpi"><span>오늘 읽은 사람</span><b>{data.members.filter((m) => m.idle_days === 0).length}명</b></div>
    <div class="card kpi"><span>평균 진도</span><b>{average}%</b></div>
    <div class="card kpi"><span>7일 이상 멈춤</span><b>{data.members.filter((m) => m.idle_days >= 7).length}명</b></div>
  </div>
  <div class="toolbar">
    <div class="seg">
      <button class:on={view === 'all'} onclick={() => (view = 'all')}>전체</button>
      <button class:on={view === 'idle'} onclick={() => (view = 'idle')}>멈춤</button>
    </div>
    <select bind:value={sort} aria-label="정렬">
      <option value="name">이름순</option><option value="affiliation">소속순</option><option value="percent">진도순</option>
    </select>
    <button class="btn ghost" onclick={download}>엑셀용 CSV 받기</button>
  </div>
  <section class="card tbl-wrap">
    <table class="tbl">
      <thead><tr><th><span class="sr">옮길 사람 고르기</span></th><th>이름</th><th>소속</th><th>진도</th><th class="num">읽은 장</th><th class="num">연속</th><th>마지막 읽음</th><th>상태</th><th></th></tr></thead>
      <tbody>
        {#each members as m (m.user_id)}
          <tr>
            <td><input type="checkbox" bind:checked={moveSel[m.user_id]} aria-label="{m.name} 선택" /></td>
            <td>{m.name}</td><td>{m.affiliation}</td>
            <td><span class="bar"><i style="width:{m.percent}%"></i></span> {m.percent}%</td>
            <td class="num">{m.done.toLocaleString()}</td><td class="num">{m.streak}일</td>
            <td>{ago(m.last_read, app.today)}</td><td><span class="pill {status(m)[1]}">{status(m)[0]}</span></td>
            <td><button class="linkbtn danger" onclick={() => removeMember(m)}>빼기</button></td>
          </tr>
        {:else}
          <tr><td colspan="9" class="muted">해당하는 참여자가 없습니다.</td></tr>
        {/each}
      </tbody>
    </table>
  </section>
  {#if otherRooms.length}
    <section class="card pad">
      <h2>다른 통독방으로 옮기기</h2>
      <p class="muted small">위 표에서 옮길 사람을 체크하고 갈 방을 고르세요. 읽은 기록은 회원에게 속해서 그대로 이어지고, 새 방의 통독표와 시작일에 맞춰 진도가 계산됩니다.</p>
      <label class="inp">갈 방
        <select bind:value={target}>
          <option value={0}>방을 고르세요</option>
          {#each otherRooms as g (g.id)}<option value={g.id}>{g.name}</option>{/each}
        </select>
      </label>
      <button class="btn block" disabled={!moveIds.length || !target} onclick={moveMembers}>{moveIds.length ? `${moveIds.length}명 옮기기` : '옮길 사람을 체크하세요'}</button>
    </section>
  {/if}
  <section class="card pad">
    <h2>회원 넣기</h2>
    <p class="muted small">이미 가입한 회원을 이 통독방에 넣습니다. 읽은 기록은 회원에게 속해서, 넣고 빼도 이어집니다.</p>
    <button class="btn ghost block" onclick={openAdd}>{adding ? '닫기' : '회원 골라서 넣기'}</button>
    {#if adding}
      <label class="inp gap">찾기<input bind:value={query} placeholder="이름, 아이디, 소속" /></label>
      {#if !everyone}
        <p class="muted">불러오는 중…</p>
      {:else}
        <ul class="pick-list">
          {#each candidates as u (u.id)}
            <li><label class="check"><input type="checkbox" bind:checked={picked[u.id]} />{u.name}<span class="muted small"> {u.username}{u.group_name ? ` · ${u.group_name}` : ''}</span></label></li>
          {:else}
            <li class="muted">넣을 수 있는 회원이 없습니다.</li>
          {/each}
        </ul>
        <button class="btn block" disabled={!pickedIds.length} onclick={addMembers}>{pickedIds.length}명 넣기</button>
      {/if}
    {/if}
  </section>
  <section class="card pad">
    <h2>가입 링크</h2>
    {#if Number(data.group.is_open)}
      <p class="muted small">이 링크로 가입하면 이 통독방에 바로 들어옵니다. 이미 회원인 사람이 로그인한 채로 열어도 들어옵니다.</p>
      <input class="linkbox" readonly value={link} onfocus={(e) => e.target.select()} aria-label="가입 링크" />
      <button class="btn ghost block" onclick={copyLink}>링크 복사</button>
    {:else}
      <p class="muted small">마감한 통독방은 링크로 들어올 수 없습니다. 위에서 회원을 직접 넣거나 아래 ‘회원에게 보이기’를 공개나 비공개로 바꾸세요.</p>
    {/if}
  </section>
  <section class="card pad">
    <h2>방 이름과 안내</h2>
    <form onsubmit={saveInfo}>
      <label class="inp">이름<input name="name" required maxlength="60" value={data.group.name} /></label>
      <label class="inp">안내 (선택)<input name="description" maxlength="255" value={data.group.description} /></label>
      <button class="btn ghost block">이름과 안내 저장</button>
    </form>
  </section>
  {#if plans.length}
    <section class="card pad">
      <h2>통독표 바꾸기</h2>
      <p class="muted small">지금은 ‘{data.group.plan_name}’입니다. 바꾸면 참여자 모두의 진도가 새 통독표로 다시 계산됩니다. 시작일, 읽는 요일, 가입 링크, 읽은 기록과 열매는 그대로이고, 이미 완주한 사람은 완주로 남습니다.</p>
      <label class="inp">새 통독표
        <select bind:value={newPlan}>
          <option value={0}>고르세요</option>
          {#each plans.filter((p) => p.id !== Number(data.group.plan_id)) as p (p.id)}<option value={p.id}>{p.name} ({p.days}일)</option>{/each}
        </select>
      </label>
      <button class="btn ghost block" disabled={busy || !newPlan} onclick={changePlan}>통독표 바꾸기</button>
    </section>
  {/if}
  <section class="card pad">
    <form onsubmit={setGoal}>
      <label class="inp">주간 열매 목표 (캐릭터 버전 ‘함께’ 화면, 0이면 인원 × 8)<input type="number" name="goal" min="0" max="100000" inputmode="numeric" value={data.group.week_goal} /></label>
      <button class="btn ghost block">목표 저장</button>
    </form>
  </section>
  <section class="card pad">
    <label class="inp">회원에게 보이기
      <select value={Number(data.group.is_open)} onchange={(e) => setShow(e.target.value)}>
        {#each SHOW as [v, label]}<option value={v}>{label}</option>{/each}
      </select>
    </label>
    <p class="muted small">{SHOW.find((x) => x[0] === Number(data.group.is_open))?.[2]}</p>
  </section>
  {#if deleting}
    <section class="card pad">
      <h2>‘{data.group.name}’ 지우기</h2>
      <p class="muted small">지운 방은 되돌릴 수 없습니다. 어느 쪽을 골라도 회원이 읽은 기록과 완주한 통독은 남습니다.</p>
      <button class="btn block" disabled={busy} onclick={() => remove('remove')}>방과 참여자의 통독을 함께 정리</button>
      <p class="muted small choice">회원 화면에서도 이 통독이 사라집니다.</p>
      <button class="btn ghost block" disabled={busy} onclick={() => remove('keep')}>방만 지우고 개인 통독으로 남기기</button>
      <p class="muted small choice">회원 화면에 통독표 이름({data.group.plan_name})으로 남아 혼자 이어 읽습니다.</p>
      <p class="actions"><button class="linkbtn" onclick={() => (deleting = false)}>취소</button></p>
    </section>
  {:else}
    <p class="actions"><button class="linkbtn danger" onclick={() => (deleting = true)}>지우기</button></p>
  {/if}
{:else}
  {#each data.groups as g (g.id)}
    <a class="card member link-card" href="#/admin/groups/{g.id}">
      <span class="spread"><b>{g.name}</b><span class="pill {Number(g.is_open) === 1 ? 'ok' : 'wait'}">{showName(g.is_open)}</span></span>
      <span class="desc">{g.plan_name} · {shortDate(g.start_date)} 시작 · {g.members}명</span>
    </a>
  {:else}
    <p class="muted">아직 공동 통독이 없습니다.</p>
  {/each}
  <section class="card pad">
    <h2>새 공동 통독</h2>
    <form onsubmit={create}>
      <label class="inp">이름<input bind:value={form.name} required maxlength="60" placeholder="예: 2027 신년 통독" /></label>
      <label class="inp">통독표
        <select bind:value={form.plan_id} required>
          <option value={0} disabled>고르세요</option>
          {#each data.plans as p}<option value={p.id}>{p.name} ({p.days}일)</option>{/each}
        </select>
      </label>
      <label class="inp">시작일<input type="date" bind:value={form.start_date} required /></label>
      <WeekdayPicker bind:weekdays={form.weekdays} bind:pace={form.pace} start={form.start_date || app.today} planDays={formPlan?.days ?? 365} />
      <label class="inp">안내 (선택)<input bind:value={form.description} maxlength="255" /></label>
      <label class="inp">회원에게 보이기
        <select bind:value={form.is_open}>{#each SHOW as [v, label]}<option value={v}>{label}</option>{/each}</select>
      </label>
      <button class="btn block" disabled={!form.plan_id}>만들기</button>
    </form>
  </section>
{/if}
