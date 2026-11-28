<script>
  import { onMount } from 'svelte';
  import { app, boot } from './lib/state.svelte.js';
  import { route, go } from './lib/router.svelte.js';
  import Icon from './components/Icon.svelte';
  import Footer from './components/Footer.svelte';
  import Auth from './views/Auth.svelte';
  import Today from './views/Today.svelte';
  import Read from './views/Read.svelte';
  import Bible from './views/Bible.svelte';
  import Plans from './views/Plans.svelte';
  import PlanDetail from './views/PlanDetail.svelte';
  import Progress from './views/Progress.svelte';
  import Me from './views/Me.svelte';
  import Notes from './views/Notes.svelte';
  import Admin from './views/Admin.svelte';

  onMount(boot);

  const page = $derived(route.parts[0] ?? '');
  const TABS = [
    { page: '', label: '오늘', icon: 'home' },
    { page: 'bible', label: '성경', icon: 'book' },
    { page: 'plans', label: '통독표', icon: 'list' },
    { page: 'progress', label: '내 진도', icon: 'chart' },
  ];
  const activeTab = $derived(page === 'read' ? 'bible' : page === 'plan' ? 'plans' : page === 'notes' ? 'progress' : page);

  $effect(() => {
    if (app.ready && app.user && (page === 'login' || page === 'join')) go('#/', true);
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
{:else}
  <header class="top">
    <a class="brand" href="#/"><img src="icon.svg" alt="" width="28" height="28" /><span>{app.site.site_name}</span></a>
    <nav class="topnav" aria-label="주 메뉴">
      {#each TABS as t}
        <a href="#/{t.page}" aria-current={activeTab === t.page ? 'page' : undefined}><Icon name={t.icon} size={18} />{t.label}</a>
      {/each}
    </nav>
    {#if app.user.role === 'admin'}
      <a class="icbtn" href="#/admin" aria-label="관리"><Icon name="gear" /></a>
    {/if}
    <a class="icbtn" href="#/me" aria-label="내 정보"><Icon name="user" /></a>
  </header>

  <main class="page" class:wide={page === 'read' || page === 'admin' || page === 'progress'}>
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
    {:else if page === 'progress'}
      <Progress />
    {:else if page === 'me'}
      <Me />
    {:else if page === 'notes'}
      <Notes />
    {:else if page === 'admin' && app.user.role === 'admin'}
      <Admin />
    {:else}
      <Today />
    {/if}
    <Footer />
  </main>

  <nav class="tabbar" aria-label="주 메뉴">
    {#each TABS as t}
      <a href="#/{t.page}" aria-current={activeTab === t.page ? 'page' : undefined}><Icon name={t.icon} />{t.label}</a>
    {/each}
  </nav>
{/if}

<div class="toast" role="status" class:show={app.toast}>{app.toast}</div>
