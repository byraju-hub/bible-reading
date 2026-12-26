<script>
  import { get, post } from '../../lib/api.js';
  import { app, refText, toast } from '../../lib/state.svelte.js';
  import { route, go } from '../../lib/router.svelte.js';
  import { fullDate, weekdayName, monthDay } from '../../lib/dates.js';
  import Buddy from '../../components/Buddy.svelte';
  import Fruit from '../../components/Fruit.svelte';
  import GiftPopup from '../../components/GiftPopup.svelte';

  let data = $state(null);
  let error = $state('');
  let latest = 0;
  const picked = $derived(Number(route.query.e ?? 0));
  const center = $derived(Number(route.query.day ?? 0));

  async function load(e, day) {
    const mine = ++latest;
    try {
      const res = await get('/game/home', { e, day });
      if (mine !== latest) return;
      data = res;
      error = '';
      app.today = res.today;
      app.game = { streak: res.streak, tokens: res.tokens };
    } catch (err) {
      if (mine === latest) error = err.message;
    }
  }
  $effect(() => { load(picked, center); });

  const path = $derived(data?.path);
  const plan = $derived(data?.enrollments.find((e) => e.id === path?.id));
  const readHref = (d) => (d.next ? `#/read/${d.next.book}/${d.next.chapter}?e=${path.id}&d=${d.day}` : null);

  /** 상황에 맞는 표정과 말 하나 */
  const moment = $derived.by(() => {
    if (!data) return null;
    const me = app.user.name;
    if (!plan) return { mood: 'wonder', text: '어떤 길로 걸어 볼까요?', action: '통독표 고르기', href: '#/plans', tone: 'green' };
    if (plan.status === 'paused') return { mood: 'wait', text: '잠시 쉬는 중이에요', action: '다시 시작', run: resume, tone: 'green' };
    if (plan.status === 'done') return { mood: 'crown', text: '완주했어요! 정말 수고했어요', action: '새 통독 고르기', href: '#/plans', tone: 'sun' };
    const go = path.start && readHref(path.start);
    if (plan.behind >= 3) return { mood: 'shock', text: `벌써 ${plan.behind}일치가 쌓였어요!`, action: plan.today_left ? '오늘 분량부터 읽기' : '밀린 날 읽기', href: go, tone: 'red' };
    if (!data.read_today && data.broken >= 2) return { mood: 'cry', text: `${data.broken}일 기록이 끊겼어요. 오늘 다시 시작해요`, action: '다시 시작', href: go, tone: 'blue' };
    if (plan.today_day < 1) return { mood: 'wonder', text: `${monthDay(plan.first_date)}부터 함께 걸어요`, action: '미리 읽기', href: go, tone: 'green' };
    if (plan.today_day > plan.days) return { mood: 'point', text: '일정은 끝났어요. 남은 분량만 마저 읽어요', action: '이어서 읽기', href: go, tone: 'green' };
    if (!plan.reading_today) return { mood: 'wait', text: '오늘은 쉬는 날이에요', action: '미리 읽기', href: go, tone: 'green' };
    if (!plan.today_left) return { mood: 'rocket', text: '오늘 통독을 해냈어요!', action: '열매 선물하기', href: '#/gift', tone: 'sun' };
    if (plan.today_left < plan.today_total) return { mood: 'wait', text: `${plan.today_left}장 남았어요`, action: '이어서 읽기', href: go, tone: 'green' };
    if (new Date().getHours() >= 19) return { mood: 'peek', text: '아직 안 읽은 거 다 보여요', action: '지금 읽기', href: go, tone: 'sun' };
    return { mood: 'point', text: `${me} 님, 오늘은 ${plan.today_left}장이면 돼요`, action: '시작하기', href: go, tone: 'green' };
  });

  // 길: 칸을 좌우로 번갈아 놓고 그 사이를 점선으로 잇는다
  const ROW = 112;
  const OFFSET = [-78, -18, 66, 18];
  const offset = (day) => OFFSET[(day - 1) % OFFSET.length];
  const road = $derived.by(() => {
    if (!path) return '';
    const p = path.days.map((d, i) => [160 + offset(d.day), i * ROW + 40]);
    return p.map(([x, y], i) => (i ? `C${p[i - 1][0]} ${p[i - 1][1] + 60} ${x} ${y - 60} ${x} ${y}` : `M${x} ${y}`)).join(' ');
  });
  const label = (d) => {
    if (plan.status !== 'active') return `${d.day}일`;
    if (d.day < path.today && d.left) return `밀린 날 · ${d.day}일`;
    if (d.day !== path.today || plan.today_day > plan.days) return `${d.day}일`;
    return `${plan.reading_today ? '오늘' : plan.today_day < 1 ? '첫날' : '다음'} · ${d.day}일`;
  };
  const shift = (day) => go(`#/?e=${path.id}&day=${day}`, true);

  async function resume() {
    try {
      await post('/enroll/update', { id: plan.id, action: 'resume' });
      await load(picked, center);
    } catch (e) { toast(e.message); }
  }
  async function reschedule() {
    if (!confirm('못 읽은 첫 날부터 다시 이어지도록 남은 일정을 뒤로 미룹니다. 계속할까요?')) return;
    try {
      await post('/enroll/update', { id: plan.id, action: 'reschedule' });
      toast('일정을 다시 짰습니다.');
      await load(picked, 0);
    } catch (e) { toast(e.message); }
  }
  async function seenThanks(t) {
    data.thanks = data.thanks.filter((x) => x.id !== t.id);
    post('/gift/thanks_seen', { id: t.id }).catch(() => {});
  }
</script>

{#if error}
  <p class="msg err">{error}</p>
  <button class="gbtn" onclick={() => load(picked, center)}>다시 시도</button>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <p class="gdate">{fullDate(data.today)} {weekdayName(data.today)}요일</p>
  {#if data.notice}<p class="notice">{data.notice}</p>{/if}
  {#each data.thanks as t (t.id)}
    <button class="thanks" onclick={() => seenThanks(t)}>
      <Fruit id={t.fruit} size={34} /><span><b>{t.name ?? '받은 분'} 님이 고마워해요</b>눌러서 닫기</span>
    </button>
  {/each}

  {#if data.enrollments.length > 1}
    <div class="chips" role="group" aria-label="통독 고르기">
      {#each data.enrollments as e (e.id)}
        <button class:on={e.id === path.id} aria-pressed={e.id === path.id} onclick={() => go(`#/?e=${e.id}`, true)}>{e.group_name ?? e.plan_name}</button>
      {/each}
    </div>
  {/if}

  {#if plan}
    <div class="banner">
      <div>
        <b>{plan.group_name ?? plan.plan_name}</b>
        <span>{Math.min(Math.max(plan.today_day, 0), plan.days)} / {plan.days}일차 · {plan.percent}%{#if plan.group} · 함께 {plan.group.members}명 평균 {plan.group.average}%{/if}</span>
      </div>
      <a href="#/plan/{plan.plan_id}?e={plan.id}">일정</a>
    </div>
  {/if}

  {#if moment}
    <div class="moment {moment.tone}">
      <Buddy mood={moment.mood} size={112} />
      <div>
        <p>{moment.text}</p>
        {#if moment.run}<button class="mini" onclick={moment.run}>{moment.action}</button>
        {:else if moment.href}<a class="mini" href={moment.href}>{moment.action}</a>{/if}
        {#if plan?.status === 'active' && plan.behind >= 3 && !plan.group_id}<button class="plainlink small" onclick={reschedule}>일정 다시 짜기</button>{/if}
      </div>
    </div>
  {/if}

  {#if path}
    <div class="trail-top">
      {#if path.days[0].day > 1}
        <button class="trail-more" onclick={() => shift(Math.max(1, path.days[0].day - 4))}>이전 길 보기</button>
      {/if}
      {#if path.late && plan.status === 'active' && path.late.day !== path.start?.day}
        <a class="trail-more late" href={readHref(path.late)}>밀린 {path.late.day}일차부터 읽기</a>
      {/if}
    </div>
    <ol class="trail" style="height:{path.days.length * ROW}px">
      <li class="road" aria-hidden="true"><svg viewBox="0 0 320 {path.days.length * ROW}" width="320" height={path.days.length * ROW}><path d={road} /></svg></li>
      {#each path.days as d, i (d.day)}
        {@const done = d.total > 0 && d.left === 0}
        {@const now = d.day === path.today && plan.status === 'active'}
        <li class="step" style="top:{i * ROW}px;transform:translateX({offset(d.day)}px)">
          <svelte:element this={readHref(d) && plan.status !== 'paused' ? 'a' : 'span'} href={readHref(d)} class="node" class:done class:now
            aria-label="{d.day}일차 {monthDay(d.date)}, {done ? '읽음' : `${d.left}곳 남음`}{d.next && !done ? `, ${refText(d.next.book, d.next.chapter)}부터` : ''}">
            {#if d.fruit !== null}<Fruit id={d.fruit} size={now ? 56 : 44} />
            {:else if done}<span class="bigcheck">✓</span>
            {:else if now}<span class="today-day">{d.day}</span>
            {:else}<span class="bud"></span>{/if}
            {#if done}<i class="tick">✓</i>{/if}
          </svelte:element>
          <small class:now>{label(d)}</small>
        </li>
      {/each}
    </ol>
    {#if path.days.at(-1).day < plan.days}
      <button class="trail-more" onclick={() => shift(path.days.at(-1).day + 4)}>다음 길 보기</button>
    {/if}
    {#if center}<button class="trail-more" onclick={() => go(`#/?e=${path.id}`, true)}>오늘로</button>{/if}
  {/if}

  <p class="links-row"><a href="#/plans">통독표</a><a href="#/progress">내 진도</a><a href="#/notes">묵상 메모</a></p>

  {#if data.gifts.length}
    {#key data.gifts[0].id}
      <GiftPopup gift={data.gifts[0]} onnext={(id) => (data.gifts = data.gifts.filter((g) => g.id !== id))} />
    {/key}
  {/if}
{/if}
