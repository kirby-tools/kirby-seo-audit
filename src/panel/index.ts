import Field from './components/Field.vue'
import BlueprintCodeField from './components/Playground/BlueprintCodeField.vue'
import ReportDialog from './components/ReportDialog.vue'
import ViewButton from './components/ViewButton.vue'
import { icons } from './config/icons'
import 'virtual:uno.css'

window.panel.plugin('johannschopplich/seo-audit', {
  viewButtons: {
    'seo-audit': ViewButton,
  },
  components: {
    'k-seo-audit-report-dialog': ReportDialog,
  },
  fields: {
    'seo-audit': Field,
    ...(__PLAYGROUND__ && {
      'playground-blueprint-code': BlueprintCodeField,
    }),
  },
  icons,
})
