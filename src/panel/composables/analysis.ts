import type { AnalysisOptions, Rating, Report, ReportStorageScope } from '../types'
import { useContent, usePanel, usePanelEvent } from 'kirbyuse'
import { computed, ref, watch } from 'vue'
import { PLUGIN_RATING_API_ROUTE } from '../constants'
import { resolveAnalyzeOn } from '../utils/analyze-on'
import { toRatingRecord } from '../utils/seo-score'
import { readStoredReport, writeStoredReport } from '../utils/storage'
import { useLogger } from './logger'
import { usePluginContext } from './plugin'
import { useSeoReview } from './seo-review'
import { isZeroOneValid } from './zero-one'

// Shared by the button and the field on the same view, so a run in either
// updates both; the reports exist only in this session.
const records = ref<Record<string, Rating>>({})
const reports = ref<Record<string, Report>>({})
const pendingLoads = new Map<string, Promise<void>>()
// One automatic run per view and language: the first participant to react
// runs it, and the others on the same view adopt its report.
const inFlightRuns = new Map<string, Promise<Report | undefined>>()

export function useAnalysis({
  resolveOptions,
  contentSelector,
  analyzeOn,
  storage,
}: {
  resolveOptions: (language: string | null) => Promise<AnalysisOptions>
  contentSelector: () => string
  analyzeOn: () => unknown
  storage?: {
    scope: () => ReportStorageScope
    isPersisted: () => boolean
  }
}) {
  const panel = usePanel()
  const logger = useLogger()
  const { currentContent, isEditable, modelPath } = useContent()
  const { runAnalysis, notifyReportError } = useSeoReview()

  const isAnalyzing = ref(false)
  const currentKey = computed(() => analysisKey(modelPath.value!, panel.language.code))
  const rating = computed(() => records.value[currentKey.value])
  const report = computed(() => reports.value[currentKey.value] ?? readSeededReport())

  async function analyze(language = panel.language.code): Promise<Report | undefined> {
    if (__ZERO_ONE__ && !isZeroOneValid()) {
      return
    }

    if (__PLAYGROUND__ && !currentContent.value.targeturl) {
      panel.notification.info('Please enter a target URL to be analyzed.')
      return
    }

    try {
      return await run(language)
    } catch (error) {
      notifyReportError(error)
    }
  }

  async function run(language: string | null): Promise<Report | undefined> {
    // A view switch during the analysis must not move its path or storage
    // scope, so both are read before the first `await`.
    const path = modelPath.value!
    const storageScope = storage?.scope()
    isAnalyzing.value = true

    try {
      const options = await resolveOptions(language)
      const newReport = await runAnalysis(path, language, contentSelector(), options)
      reports.value = {
        ...reports.value,
        [analysisKey(path, language)]: newReport,
      }

      if (storageScope && storage?.isPersisted()) {
        writeStoredReport({ ...storageScope, language }, newReport)
      }

      if (!__PLAYGROUND__) {
        storeRating(path, language, newReport)
      }

      // A run belongs to the language it started in.
      return panel.language.code === language ? newReport : undefined
    } finally {
      isAnalyzing.value = false
    }
  }

  /**
   * Stores the record of a run. Without `isEditable` the server would refuse
   * the write, so the record stays in this session.
   */
  async function storeRating(path: string, language: string | null, newReport: Report) {
    const record = toRatingRecord(newReport, newReport.version)

    setRecord(path, language, {
      ...record,
      timestamp: Math.floor(Date.now() / 1000),
      isStale: false,
    })

    if (!isEditable.value) return

    try {
      setRecord(
        path,
        language,
        await panel.api.post<Rating>(
          PLUGIN_RATING_API_ROUTE,
          { path, ...record },
          { language, silent: true },
        ),
      )
    } catch (error) {
      logger.error(error)
    }
  }

  function setRecord(path: string, language: string | null, record: Rating) {
    records.value = {
      ...records.value,
      [analysisKey(path, language)]: record,
    }
  }

  function readSeededReport() {
    if (!storage?.isPersisted()) return

    const storedReport = readStoredReport(storage.scope())

    // A report stored before 3.5 carries no ratings and is discarded.
    return storedReport?.ratings ? storedReport : undefined
  }

  function loadRating() {
    const path = modelPath.value!
    const language = panel.language.code
    const key = analysisKey(path, language)

    if (pendingLoads.has(key)) return pendingLoads.get(key)

    const request = panel.api
      .get<Rating>(PLUGIN_RATING_API_ROUTE, { path }, { language, silent: true })
      .then((response) => setRecord(path, language, response))
      .catch((error) => logger.error(error))
      .finally(() => pendingLoads.delete(key))

    pendingLoads.set(key, request)

    return request
  }

  async function onPublish({ language }: { language: string | null }) {
    try {
      const { config } = await usePluginContext()

      // The publish changed the content, so a stored rating is stale now.
      if (resolveAnalyzeOn(analyzeOn(), config.analyzeOn) !== 'publish') {
        await loadRating()
        return
      }

      const key = analysisKey(modelPath.value!, language)
      if (inFlightRuns.has(key)) return

      const pendingRun = run(language).finally(() => inFlightRuns.delete(key))
      inFlightRuns.set(key, pendingRun)
      await pendingRun
    } catch (error) {
      logger.error(error)
      await loadRating()
    }
  }

  function reloadFreshRatingOfChanges() {
    if (rating.value?.version === 'changes' && !rating.value.isStale) {
      loadRating()
    }
  }

  if (!__PLAYGROUND__) {
    // A view button survives the move to another model of the same kind, so
    // the model path is watched along with the language.
    watch(currentKey, () => loadRating(), { immediate: true })

    usePanelEvent('content.publish', onPublish)
    usePanelEvent('content.save', reloadFreshRatingOfChanges)
    usePanelEvent('content.discard', reloadFreshRatingOfChanges)
  }

  return {
    analyze,
    isAnalyzing,
    rating,
    report,
  }
}

function analysisKey(path: string, language?: string | null) {
  return `${path}:${language ?? ''}`
}
