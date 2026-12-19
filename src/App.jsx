import { t } from "./config/labels";
import { useEffect, useRef } from 'react';
import { Loader } from 'lucide-react';
import { loadConferenceConfig } from './config/configLoader';
import useConferenceWebRTC from './hooks/useConferenceWebRTC';
import useConferenceStore from './store/useConferenceStore';
import { initializeTheme, setDefaultTheme } from './services/theme';
import Lobby from './components/Lobby';
import Meeting from './components/Meeting';
import StatusView from './components/StatusView';
export default function App({ extensions } = {}) {
  const {
    config,
    currentView,
    error,
    setConfig,
    setError
  } = useConferenceStore();
  const initialized = useRef(false);
  const conference = useConferenceWebRTC(extensions);
  const Checklist = extensions?.Checklist;
  useEffect(() => {
    if (initialized.current) return;
    initialized.current = true;
    initializeTheme();
    loadConferenceConfig().then(config => { setDefaultTheme(config.conference?.defaultTheme); setConfig(config); }).catch(setError);
  }, [setConfig, setError]);
  useEffect(() => {
    if (!config?.presenceUrl || currentView !== 'Meeting') return;
    const send = present => fetch(config.presenceUrl, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ room: config.channel, csrf: config.presenceCsrf, present }) }).catch(() => {});
    send(true); const timer = setInterval(() => send(true), 20000);
    return () => { clearInterval(timer); send(false); };
  }, [config?.presenceUrl, config?.presenceCsrf, config?.channel, currentView]);
  if (currentView === 'Loading') {
    return <StatusView icon={<Loader className="h-8 w-8 animate-spin" />} title={t("Loading meeting")} message={t("Preparing VideoWhisper conference configuration.")} />;
  }
  if (currentView === 'Denied') {
    return <StatusView title={t("Conference not configured")} message={config?.deny || error} />;
  }
  if (currentView === 'Error') {
    return <>{Checklist && <Checklist conference={conference} />}<StatusView title={t("Conference error")} message={error} /></>;
  }
  if (currentView === 'Meeting') return <>{Checklist && <Checklist conference={conference} />}<Meeting conference={conference} Gallery={extensions?.Gallery} /></>;
  return <>{Checklist && <Checklist conference={conference} />}<Lobby conference={conference} Options={extensions?.LobbyOptions} /></>;
}
