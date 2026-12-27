<script>
  import { onMount, untrack } from 'svelte';
  import { app, boot, isCharacter, refreshGame, toast } from './lib/state.svelte.js';
  import { post } from './lib/api.js';
  import { route, go, dropInvite } from './lib/router.svelte.js';
  import Icon from './components/Icon.svelte';
  import Footer from './components/Footer.svelte';
  import Fruit from './components/Fruit.svelte';
  import Auth from './views/Auth.svelte';
  import Today from './views/Today.svelte';
  import Read from './views/Read.svelte';
  import Bible from './views/Bible.svelte';
  import Plans from './views/Plans.svelte';
  import PlanDetail from './views/PlanDetail.svelte';
  import Progress from './views/Progress.svelte';
  import Me from './views/Me.svelte';
  import Group from './views/Group.svelte';
  import Notes from './views/Notes.svelte';
  import Admin from './views/Admin.svelte';
  import Path from './views/game/Path.svelte';
  import Streak from './views/game/Streak.svelte';
  import Basket from './views/game/Basket.svelte';
  import Send from './views/game/Send.svelte';
  import Together from './views/game/Together.svelte';

  onMount(boot);

  const page = $derived(route.parts[0] ?? '');
  const character = $derived(isCharacter());
  const TABS = $derived(character
    ? [
      { page: '', label: '통독 길', icon: 'path' },
      { page: 'bible', label: '성경', icon: 'book' },
      { page: 'basket', label: '바구니', icon: 'basket' },
      { page: 'together', label: '함께', icon: 'people' },
    ]
    : [
      { page: '', label: '오늘', icon: 'home' },
      { page: 'bible', label: '성경', icon: 'book' },
      { page: 'plans', label: '통독표', icon: 'list' },
      { page: 'progress', label: '내 진도', icon: 'chart' },
    ]);
  const SAME = { read: 'bible', plan: 'plans', group: 'plans', notes: 'progress' };
  const SAME_CHARACTER = { read: 'bible', gift: 'basket', group: 'together', streak: '', plans: '', plan: '', progress: '', notes: '' };
  const activeTab = $derived((character ? SAME_CHARACTER : SAME)[page] ?? page);
  // 날짜가 바뀌면 다시 그릴 보기 화면. 글을 쓰는 중일 수 있는 화면(본문, 메모, 통독표, 관리)은 그대로 둔다
  const LIVE = ['', 'progress', 'streak', 'basket', 'together', 'group', 'plan'];
  const live = $derived(LIVE.includes(page) ? app.fresh : 0);
  // 화면을 옮길 때마다 머리의 연속일·열매 수를 새로 읽는다
  $effect(() => {
    page;
    app.fresh;
    if (app.ready && character) refreshGame();
  });

  // 통독방 가입 링크(#/join?g=번호&k=코드): 방에 들어간 뒤에 첫 화면을 그린다
  let entering = $state(false);
  const invited = $derived((page === 'login' || page === 'join') && Number(route.query.g ?? 0) > 0);
  $effect(() => {
    if (app.ready && app.user && (page === 'login' || page === 'join')) {
      const g = Number(route.query.g ?? 0);
      if (g && !untrack(() => entering)) {
        entering = true;
        post('/enroll', { group_id: g, code: route.query.k ?? '' })
          .then(() => { dropInvite(); toast('통독방에 들어왔어요.'); })
          .catch((e) => { if (e.code !== 'offline') dropInvite(); toast(e.message); }).finally(() => (entering = false));
      }
      go('#/', true);
    }
  });
</script>

{#if app.error}
  <div class="center">
    <p>{app.error}</p>
    <button class="btn" onclick={boot}>다시 시도</button>
  </div>
{:else if !app.ready}
  <div class="center"><p class="muted">불러오는 중…</p></div>
{:else if !app.user}
  <Auth mode={page === 'join' ? 'join' : 'login'} />
{:else if entering || invited}
  <div class="center"><p class="muted">통독방에 들어가는 중…</p></div>
{:else}
  <header class="top">
    <a class="brand" href="#/"><img src="icon.svg" alt="" width="28" height="28" /><span>{app.site.site_name}</span></a>
    {#if character}
      <div class="hud">
        <a href="#/streak" aria-label="연속 {app.game.streak}일"><span class="flame" aria-hidden="true"></span><b>{app.game.streak}</b>일</a>
        <a href="#/basket" aria-label="가진 열매 {app.game.tokens}개"><Fruit id={5} size={24} /><b>{app.game.tokens}</b>개</a>
      </div>
    {/if}
    <nav class="topnav" aria-label="주 메뉴">
      {#each TABS as t}
        <a href="#/{t.page}" aria-current={activeTab === t.page ? 'page' : undefined}><Icon name={t.icon} size={18} />{t.label}</a>
      {/each}
    </nav>
    {#if app.site.home_url}
      <a class="icbtn" href={app.site.home_url} aria-label="교회 홈페이지" title="교회 홈페이지"><Icon name="home" /></a>
    {/if}
    {#if app.user.role === 'admin'}
      <a class="icbtn" href="#/admin" aria-label="관리"><Icon name="gear" /></a>
    {/if}
    <a class="icbtn" href="#/me" aria-label="내 정보"><Icon name="user" /></a>
  </header>

  <main class="page" class:wide={page === 'read' || page === 'admin' || page === 'progress'}>
    {#key live}
    {#if page === 'read'}
      {#key `${route.parts[1]}/${route.parts[2]}/${route.query.e ?? 0}/${route.query.d ?? 0}`}
        <Read book={Number(route.parts[1])} chapter={Number(route.parts[2])} enrollment={Number(route.query.e ?? 0)} day={Number(route.query.d ?? 0)} focus={Number(route.query.v ?? 0)} />
      {/key}
    {:else if page === 'bible'}
      <Bible />
    {:else if page === 'plans'}
      <Plans />
    {:else if page === 'plan'}
      {#key route.parts.join('/') + (route.query.e ?? '')}
        <PlanDetail id={Number(route.parts[1])} enrollment={Number(route.query.e ?? 0)} />
      {/key}
    {:else if page === 'group'}
      <!-- 참여자 현황: 캐릭터 버전은 ‘함께’ 화면 -->
      {#key route.parts[1]}
        {#if character}<Together id={Number(route.parts[1])} />{:else}<Group id={Number(route.parts[1])} />{/if}
      {/key}
    {:else if page === 'progress'}
      <Progress />
    {:else if page === 'me'}
      <Me />
    {:else if page === 'notes'}
      <Notes />
    {:else if page === 'admin' && app.user.role === 'admin'}
      <Admin />
    {:else if character && page === 'streak'}
      <Streak />
    {:else if character && page === 'basket'}
      <Basket />
    {:else if character && page === 'gift'}
      <Send />
    {:else if character && page === 'together'}
      <Together />
    {:else if character}
      <Path />
    {:else}
      <Today />
    {/if}
    {/key}
    <Footer />
  </main>

  <nav class="tabbar" aria-label="주 메뉴">
    {#each TABS as t}
      <a href="#/{t.page}" aria-current={activeTab === t.page ? 'page' : undefined}><Icon name={t.icon} />{t.label}</a>
    {/each}
  </nav>
{/if}

<div class="toast" role="status" class:show={app.toast}>{app.toast}</div>
