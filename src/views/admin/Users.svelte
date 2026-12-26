<script>
  import { onMount } from 'svelte';
  import { get, post } from '../../lib/api.js';
  import { app, toast } from '../../lib/state.svelte.js';
  import { ago } from '../../lib/dates.js';

  let users = $state(null);
  let error = $state('');
  let search = $state('');
  let open = $state(0);
  let detail = $state(null);
  let temp = $state(null);

  async function load() {
    try { users = (await get('/admin/users')).users; } catch (e) { error = e.message; }
  }
  onMount(load);

  const shown = $derived(
    (users ?? []).filter((u) => `${u.name} ${u.username} ${u.group_name}`.toLowerCase().includes(search.trim().toLowerCase())),
  );
  const STATUS = { active: ['사용', 'ok'], pending: ['승인 대기', 'wait'], blocked: ['정지', 'late'] };

  async function toggle(u) {
    temp = null;
    detail = null;
    target = 0;
    open = open === u.id ? 0 : u.id;
    if (!open) return;
    try {
      const r = await get('/admin/user', { id: u.id });
      if (open === u.id) detail = r;
    } catch (e) { toast(e.message); }
  }
  // 통독방 넣기·옮기기·빼기
  let rooms = $state([]);
  let target = $state(0);
  onMount(async () => {
    try { rooms = (await get('/admin/groups')).groups.map((g) => ({ id: Number(g.id), name: g.name, open: Number(g.is_open) })); } catch { /* 방 관리만 못 씀 */ }
  });
  const mine = $derived((detail?.enrollments ?? []).filter((e) => e.group_id));
  const others = $derived(rooms.filter((r) => !mine.some((e) => e.group_id === r.id)));
  const goal = $derived(others.find((r) => r.id === target));
  async function room(u, path, body, done, question) {
    if (question && !confirm(question)) return;
    try {
      const r = await post(path, body);
      toast(r.skipped.length ? `바꾸지 못했습니다: ${r.skipped.join(', ')}` : done);
      target = 0;
      const next = await get('/admin/user', { id: u.id });
      if (open === u.id) detail = next;
    } catch (e) { toast(e.message); }
  }
  const putIn = (u) => room(u, '/admin/group/members', { id: goal.id, add: [u.id] }, `‘${goal.name}’에 넣었습니다.`);
  const takeOut = (u, e) => room(u, '/admin/group/members', { id: e.group_id, remove: [u.id] }, `‘${e.group_name}’에서 뺐습니다.`,
    `${u.name} 님을 ‘${e.group_name}’에서 뺄까요? 읽은 기록은 그대로 남습니다.`);
  const moveTo = (u, e) => room(u, '/admin/group/move', { from: e.group_id, to: goal.id, users: [u.id] }, `‘${goal.name}’으로 옮겼습니다.`,
    `${u.name} 님을 ‘${e.group_name}’에서 ‘${goal.name}’으로 옮길까요? 읽은 기록은 그대로 이어집니다.`);
  async function act(u, action, extra = {}, question = '') {
    if (question && !confirm(question)) return;
    try {
      const r = await post('/admin/user', { id: u.id, action, ...extra });
      if (r.password) temp = { id: u.id, password: r.password };
      else toast('처리했습니다.');
      if (action === 'delete') open = 0;
      await load();
    } catch (e) { toast(e.message); }
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !users}
  <p class="muted">불러오는 중…</p>
{:else}
  <label class="inp"><span class="sr">회원 검색</span><input type="search" bind:value={search} placeholder="이름·아이디·소속 검색" /></label>
  <p class="muted small">{shown.length}명</p>
  {#if app.site.raju}
    <p class="muted small">사용 정지, 관리자 지정, 비밀번호 초기화는 <a href={app.site.raju.admin_url} target="_top">통합 로그인 관리</a>에서 합니다.</p>
  {/if}
  {#each shown as u (u.id)}
    <article class="card member">
      <button class="plan-pick" aria-expanded={open === u.id} onclick={() => toggle(u)}>
        <span class="spread">
          <span><b>{u.name}</b> <span class="muted small">{u.username}{u.group_name ? ` · ${u.group_name}` : ''}</span></span>
          <span>
            {#if u.role === 'admin'}<span class="pill ok">관리자</span>{/if}
            <span class="pill {STATUS[u.status][1]}">{STATUS[u.status][0]}</span>
          </span>
        </span>
        <span class="desc">읽은 장 {u.chapters} · 마지막 읽음 {ago(u.last_read, app.today)}</span>
      </button>
      {#if open === u.id}
        {#if detail}
          <p class="small">연속 {detail.stats.streak}일 · 읽은 날 {detail.stats.days}일{u.email ? ` · ${u.email}` : ''}</p>
          {#each detail.cycles as c}
            <p class="small">{c.nth ? `${c.nth}독` : `중간 기록 ${c.chapters}장`} — {c.from} ~ {c.to}</p>
          {/each}
          {#each detail.enrollments as e}
            <p class="small">{e.group_name ?? e.plan_name} — {e.percent}%{e.behind ? ` (${e.behind}일 밀림)` : ''}</p>
          {/each}
        {/if}
        {#if detail && u.status === 'active' && rooms.length}
          <div class="rooms">
            <label class="inp">통독방에 넣기·옮기기
              <select bind:value={target}>
                <option value={0}>방을 고르세요</option>
                {#each others as r (r.id)}<option value={r.id}>{r.name}{r.open ? '' : ' (마감)'}</option>{/each}
              </select>
            </label>
            {#if goal}<p class="actions"><button class="linkbtn" onclick={() => putIn(u)}>‘{goal.name}’에 넣기</button></p>{/if}
            {#each mine as e (e.id)}
              <p class="actions"><span>{e.group_name}</span>
                {#if goal}<button class="linkbtn" onclick={() => moveTo(u, e)}>여기서 ‘{goal.name}’으로 옮기기</button>{/if}
                <button class="linkbtn danger" onclick={() => takeOut(u, e)}>빼기</button></p>
            {/each}
          </div>
        {/if}
        {#if temp?.id === u.id}
          <p class="msg">임시 비밀번호: <code>{temp.password}</code><br />지금만 보입니다. 회원에게 알려 주세요.</p>
        {/if}
        <p class="actions">
          {#if u.status !== 'active' && !app.site.raju}<button class="linkbtn" onclick={() => act(u, 'activate')}>{u.status === 'pending' ? '승인' : '정지 해제'}</button>{/if}
          {#if u.id !== app.user.id}
            {#if !app.site.raju}
            {#if u.status === 'active'}<button class="linkbtn" onclick={() => act(u, 'block', {}, `${u.name} 님을 정지할까요?`)}>정지</button>{/if}
            <button class="linkbtn" onclick={() => act(u, 'role', { role: u.role === 'admin' ? 'member' : 'admin' }, u.role === 'admin' ? '관리자 권한을 뺄까요?' : `${u.name} 님을 관리자로 지정할까요?`)}>
              {u.role === 'admin' ? '관리자 해제' : '관리자 지정'}
            </button>
            <button class="linkbtn" onclick={() => act(u, 'reset', {}, `${u.name} 님의 비밀번호를 초기화할까요?`)}>비밀번호 초기화</button>
            {/if}
            <button class="linkbtn danger" onclick={() => act(u, 'delete', {}, `${u.name} 님의 계정, 읽은 기록, 통독 기록, 형광펜 표시, 묵상 메모를 모두 지웁니다. 되돌릴 수 없습니다.`)}>삭제</button>
          {/if}
        </p>
      {/if}
    </article>
  {/each}
{/if}
