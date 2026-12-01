import { useEffect, useRef, useState } from 'react';
import { Alert, Avatar, Box, Button, CircularProgress, Dialog, DialogActions, DialogContent, DialogTitle, Paper, Stack, Tab, Tabs, TextField, Typography } from '@mui/material';
import PeopleRounded from '@mui/icons-material/PeopleRounded';
import StudySidebar from '../../components/layout/StudySidebar';
import { apiRequest } from '../../lib/api';
import '../Trail/Trail.css';

type Person = { id: number; name: string; relationship: 'none' | 'friends' | 'incoming' | 'outgoing' };
type Lists = { friends: Person[]; incoming: Person[]; outgoing: Person[] };
type Results = { items: Person[]; nextCursor: number | null };
type View = keyof Lists | 'discover';

export default function Friends() {
  const [view, setView] = useState<View>('friends');
  const [lists, setLists] = useState<Lists>({ friends: [], incoming: [], outgoing: [] });
  const [results, setResults] = useState<Results>({ items: [], nextCursor: null });
  const [query, setQuery] = useState('');
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [revision, setRevision] = useState(0);
  const [removing, setRemoving] = useState<Person | null>(null);
  const generation = useRef(0);

  useEffect(() => {
    const current = ++generation.current;
    let active = true;
    const timer = window.setTimeout(() => {
      setLoading(true);
      setError('');
      Promise.all([
        apiRequest<Lists>('/api/friends'),
        apiRequest<Results>(`/api/people?q=${encodeURIComponent(query)}`),
      ]).then(([nextLists, nextResults]) => {
        if (!active || current !== generation.current) return;
        setLists(nextLists);
        setResults(nextResults);
      }).catch((cause: Error) => {
        if (active && current === generation.current) setError(cause.message);
      }).finally(() => {
        if (active && current === generation.current) setLoading(false);
      });
    }, 250);
    return () => { window.clearTimeout(timer); active = false; };
  }, [query, revision]);

  const act = async (person: Person, action: 'request' | 'accept' | 'remove') => {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      await apiRequest(`/api/friends/${person.id}${action === 'accept' ? '/accept' : ''}`, {
        method: action === 'remove' ? 'DELETE' : 'POST',
      });
      setMessage(action === 'request' ? 'Solicitação enviada.' : action === 'accept' ? `Você e ${person.name} agora são amigos!` : 'Lista atualizada.');
      setRemoving(null);
      setRevision(value => value + 1);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Não foi possível atualizar a amizade.');
    } finally { setBusy(false); }
  };

  const more = async () => {
    const current = generation.current;
    setBusy(true);
    try {
      const next = await apiRequest<Results>(`/api/people?q=${encodeURIComponent(query)}&after=${results.nextCursor}`);
      if (current === generation.current) setResults(previous => ({ items: [...previous.items, ...next.items], nextCursor: next.nextCursor }));
    } catch (cause) {
      if (current === generation.current) setError(cause instanceof Error ? cause.message : 'Não foi possível carregar mais pessoas.');
    } finally { setBusy(false); }
  };

  const people = view === 'discover' ? results.items : lists[view];
  const empty = {
    friends: 'Sua lista de amigos está começando. Encontre pessoas para estudar com você.',
    incoming: 'Nenhuma solicitação recebida por enquanto.',
    outgoing: 'Você não tem solicitações aguardando resposta.',
    discover: 'Nenhuma pessoa encontrada. Tente outro nome.',
  };
  return <div className="trail-app">
    <StudySidebar current="friends" />
    <div className="trail-workspace">
      <header className="trail-topbar"><span>Comunidade</span><span>Aprender fica melhor com companhia</span></header>
      <Box component="main" sx={{ p: { xs: 2, md: 5 }, maxWidth: 1100, width: '100%', boxSizing: 'border-box' }}>
        <Stack direction="row" spacing={2} sx={{ mb: 3, alignItems: 'center' }}>
          <Avatar sx={{ bgcolor: '#315844', width: 56, height: 56 }}><PeopleRounded /></Avatar>
          <div><Typography component="h1" variant="h4" sx={{ fontWeight: 800 }}>Amigos</Typography>
            <Typography color="text.secondary">Encontre outros estudantes e acompanhe suas amizades.</Typography></div>
        </Stack>
        {message && <Alert severity="success" onClose={() => setMessage('')} sx={{ mb: 2 }}>{message}</Alert>}
        {error && <Alert severity="error" sx={{ mb: 2 }} action={<Button color="inherit" onClick={() => setRevision(value => value + 1)}>Tentar novamente</Button>}>{error}</Alert>}
        <Button disabled={loading || busy} onClick={() => setRevision(value => value + 1)} sx={{ mb: 1 }}>Atualizar listas</Button>
        <Tabs value={view} onChange={(_, next: View) => setView(next)} variant="scrollable" scrollButtons="auto" aria-label="Listas de amizades" sx={{ mb: 3 }}>
          <Tab value="friends" label={`Meus amigos (${lists.friends.length})`} />
          <Tab value="incoming" label={`Recebidas (${lists.incoming.length})`} />
          <Tab value="outgoing" label={`Enviadas (${lists.outgoing.length})`} />
          <Tab value="discover" label="Encontrar pessoas" />
        </Tabs>
        {view === 'discover' && <TextField fullWidth label="Buscar pelo nome" value={query} onChange={event => setQuery(event.target.value)} slotProps={{ htmlInput: { maxLength: 100 } }} sx={{ mb: 3 }} />}
        {loading ? <Box role="status" sx={{ py: 5, textAlign: 'center' }}><CircularProgress aria-label="Carregando pessoas" /></Box> : <>
          {!people.length && <Paper variant="outlined" sx={{ p: 4, textAlign: 'center' }}>
            <Typography>{empty[view]}</Typography>
            {view === 'friends' && <Button sx={{ mt: 2 }} onClick={() => setView('discover')}>Encontrar pessoas</Button>}
          </Paper>}
          <Stack spacing={2}>
            {people.map(person => <Paper key={person.id} component="article" aria-label={person.name} variant="outlined" sx={{ p: 2.5 }}>
              <Stack direction={{ xs: 'column', sm: 'row' }} spacing={2} sx={{ alignItems: { sm: 'center' } }}>
                <Avatar aria-hidden="true">{person.name.slice(0, 1).toUpperCase()}</Avatar>
                <Box sx={{ flex: 1, minWidth: 0 }}><Typography sx={{ fontWeight: 700, overflowWrap: 'anywhere' }}>{person.name}</Typography>
                  <Typography variant="body2" color="text.secondary">Estudante #{person.id} · {{ none: 'Conheça alguém novo', friends: 'Na sua lista de amigos', incoming: 'Quer ser seu amigo', outgoing: 'Aguardando resposta' }[person.relationship]}</Typography></Box>
                <Stack direction="row" spacing={1} sx={{ flexWrap: 'wrap' }} useFlexGap>
                  {person.relationship === 'none' && <Button variant="contained" disabled={busy} onClick={() => act(person, 'request')}>Adicionar amigo</Button>}
                  {person.relationship === 'incoming' && <><Button variant="contained" disabled={busy} onClick={() => act(person, 'accept')}>Aceitar</Button><Button disabled={busy} onClick={() => act(person, 'remove')}>Recusar</Button></>}
                  {person.relationship === 'outgoing' && <Button disabled={busy} onClick={() => act(person, 'remove')}>Cancelar solicitação</Button>}
                  {person.relationship === 'friends' && <Button color="inherit" disabled={busy} onClick={() => setRemoving(person)}>Remover amigo</Button>}
                </Stack>
              </Stack>
            </Paper>)}
          </Stack>
          {view === 'discover' && results.nextCursor !== null && <Button disabled={busy} onClick={more} sx={{ mt: 2 }}>Carregar mais pessoas</Button>}
        </>}
      </Box>
    </div>
    <Dialog open={removing !== null} onClose={() => { if (!busy) setRemoving(null); }} aria-labelledby="remove-friend-title">
      <DialogTitle id="remove-friend-title">Remover amizade?</DialogTitle>
      <DialogContent>Você e {removing?.name} deixarão de aparecer nas listas de amigos um do outro.</DialogContent>
      <DialogActions><Button disabled={busy} onClick={() => setRemoving(null)}>Voltar</Button><Button color="error" disabled={busy} onClick={() => removing && act(removing, 'remove')}>Remover</Button></DialogActions>
    </Dialog>
  </div>;
}
