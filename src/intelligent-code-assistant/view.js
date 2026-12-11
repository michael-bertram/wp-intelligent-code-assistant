import {
  store,
  getContext,
  getElement,
} from '@wordpress/interactivity';

import {
  buildAIContext,
  formatAIItems,
  requestAICapability,
} from './ai-context';

import {
  ANALYTICS_EVENTS,
  recordAnalyticsEvent,
} from './analytics';
import { pluginRestUrl } from './rest-url';

const STORAGE_KEY = 'wpe_tasks';
const PREFS_KEY = 'wpe_assistant_prefs';
const READER_THEMES = ['auto', 'light', 'dark'];
const READER_TEXT_SIZES = ['sm', 'md', 'lg'];
const READER_THEME_LABELS = {
  auto: 'Theme: match code block',
  light: 'Theme: light',
  dark: 'Theme: dark',
};
const READER_TEXT_SIZE_LABELS = {
  sm: 'Text size: small',
  md: 'Text size: medium',
  lg: 'Text size: large',
};

function readReaderPrefs() {
  try {
    const stored = JSON.parse(localStorage.getItem(PREFS_KEY) || '{}');
    return {
      theme: READER_THEMES.includes(stored?.theme) ? stored.theme : 'auto',
      size: READER_TEXT_SIZES.includes(stored?.size) ? stored.size : 'md',
    };
  } catch (error) {
    return { theme: 'auto', size: 'md' };
  }
}

function saveReaderPrefs(context) {
  try {
    localStorage.setItem(
      PREFS_KEY,
      JSON.stringify({
        theme: context.readerTheme,
        size: context.readerTextSize,
      })
    );
  } catch (error) {
    // Preferences are a convenience; the assistant works without storage.
  }
}

/**
 * Apply the reader's remembered theme and text size the first time the
 * assistant opens in a block.
 *
 * @param {Object} context Block context from the Interactivity API.
 */
function applyReaderPrefs(context) {
  if (context.readerPrefsApplied) {
    return;
  }

  const prefs = readReaderPrefs();
  context.readerTheme = prefs.theme;
  context.readerTextSize = prefs.size;
  context.readerPrefsApplied = true;
}

function getAIErrorMessage(response) {
  const status = Number(response?.status || 0);

  // Prefer the safe, user-facing message returned by the REST API. This makes
  // validation and configuration failures diagnosable instead of collapsing
  // every failure into the same generic message.
  if (typeof response?.message === 'string' && response.message.trim()) {
    return response.message.trim();
  }

  if (status === 429) {
    return 'AI assistance is temporarily unavailable because the request limit has been reached. Please try again later.';
  }

  if (status === 503) {
    return 'The AI service is currently unavailable. Check that a compatible AI provider is configured, then try again.';
  }

  return 'Unable to generate an AI response right now. Please try again.';
}

/**
 * Load a few starter questions for the Ask view, once per code example.
 *
 * Suggestions are optional. A failure is silent and simply leaves the list
 * empty, and the next time the Ask view opens it tries again. The server
 * caches what it generates, so retrying is cheap.
 *
 * @param {Object} context Block context from the Interactivity API.
 */
function* loadSuggestedQuestions(context) {
  if (context.suggestionsLoaded || context.isLoadingSuggestions) {
    return;
  }

  // Questions written by the author are shown as they are, with no AI call.
  if (Array.isArray(context.starterQuestions) && context.starterQuestions.length) {
    context.suggestedQuestions = context.starterQuestions.slice(0, 3);
    context.suggestionsLoaded = true;
    return;
  }

  if (context.suggestionsEnabled === false) {
    return;
  }

  context.isLoadingSuggestions = true;

  try {
    const response = yield requestAICapability(
      'suggest-questions',
      buildAIContext(context)
    );

    const questions = Array.isArray(response?.questions)
      ? response.questions
          .filter((item) => typeof item === 'string' && item.trim())
          .map((item) => item.trim())
          .slice(0, 3)
      : [];

    context.suggestedQuestions = questions;
    context.suggestionsLoaded = questions.length > 0;
  } catch (error) {
    context.suggestedQuestions = [];
  } finally {
    context.isLoadingSuggestions = false;
  }
}

/**
 * Send a reader's question about the code and show the answer.
 *
 * Shared by the question form and the suggested question buttons.
 *
 * @param {Object} context Block context from the Interactivity API.
 * @param {string} question Trimmed, non-empty question.
 * @param {string} source 'typed' or 'suggested', so insights can show which questions came from suggestions.
 */
function* askCodeQuestion(context, question, source = 'typed') {
  if (context.isSubmittingQuestion) {
    return;
  }

  recordAnalyticsEvent(ANALYTICS_EVENTS.ASK_QUESTION, context, { question, source });

  context.isSubmittingQuestion = true;
  context.codeQuestionError = '';
  context.codeAnswer = '';

  try {
    const response = yield requestAICapability(
      'ask-code',
      buildAIContext(context, { question })
    );

    if (
      response &&
      typeof response.answer === 'string' &&
      response.answer.trim()
    ) {
      context.codeAnswer = response.answer.trim();
    } else {
      context.codeQuestionError = getAIErrorMessage(response);
    }
  } catch (error) {
    context.codeQuestionError =
      'The request could not reach the site. Check your connection and try again.';
  } finally {
    context.isSubmittingQuestion = false;
  }
}

const { state } = store('ica', {
  state: {
    currentlyOpenId: null,
    registeredIds: [],
    tasks: {},
    _storageLoaded: false,

    get isAssistantMenu() {
      return getContext().aiAssistantView === 'menu';
    },

    get isAssistantExplain() {
      return getContext().aiAssistantView === 'explain';
    },

    get isAssistantExplainLine() {
      return getContext().aiAssistantView === 'explain-line';
    },

    get isAssistantAsk() {
      return getContext().aiAssistantView === 'ask';
    },

    get isAssistantCheck() {
      return getContext().aiAssistantView === 'check';
    },

    get readerThemeLabel() {
      return READER_THEME_LABELS[getContext().readerTheme] || READER_THEME_LABELS.auto;
    },

    get readerTextSizeLabel() {
      return (
        READER_TEXT_SIZE_LABELS[getContext().readerTextSize] ||
        READER_TEXT_SIZE_LABELS.md
      );
    },

    get expandToggleLabel() {
      const context = getContext();
      return context.isAssistantExpanded
        ? context.collapseLabel
        : context.expandLabel;
    },

    get totalTasks() {
      return state.registeredIds.length;
    },

    get completedTasks() {
      return state.registeredIds.filter((id) => state.tasks[id]).length;
    },

    get progressPercent() {
      if (!state.totalTasks) {
        return 0;
      }

      return Math.round(
        (state.completedTasks / state.totalTasks) * 100
      );
    },

    get progressBarStyle() {
      return `width: ${state.progressPercent}%; transition: width 0.5s ease;`;
    },

    get isAllDone() {
      return (
        state.totalTasks > 0 &&
        state.completedTasks === state.totalTasks
      );
    },

    get isCheckOption0Correct() {
      const context = getContext();
      return context.hasAnsweredCheck && context.checkCorrectAnswer === 0;
    },

    get isCheckOption1Correct() {
      const context = getContext();
      return context.hasAnsweredCheck && context.checkCorrectAnswer === 1;
    },

    get isCheckOption2Correct() {
      const context = getContext();
      return context.hasAnsweredCheck && context.checkCorrectAnswer === 2;
    },

    get isCheckOption0Incorrect() {
      const context = getContext();
      return (
        context.hasAnsweredCheck &&
        context.selectedCheckAnswer === 0 &&
        context.checkCorrectAnswer !== 0
      );
    },

    get isCheckOption1Incorrect() {
      const context = getContext();
      return (
        context.hasAnsweredCheck &&
        context.selectedCheckAnswer === 1 &&
        context.checkCorrectAnswer !== 1
      );
    },

    get isCheckOption2Incorrect() {
      const context = getContext();
      return (
        context.hasAnsweredCheck &&
        context.selectedCheckAnswer === 2 &&
        context.checkCorrectAnswer !== 2
      );
    },
  },

  actions: {
    openAssistant() {
      const context = getContext();
      applyReaderPrefs(context);
      context.aiAssistantOpen = true;
      context.aiAssistantView = 'menu';
    },

    closeAssistant() {
      const context = getContext();
      context.aiAssistantOpen = false;
      context.aiAssistantView = 'menu';
    },

    showAssistantMenu() {
      const context = getContext();
      context.aiAssistantView = 'menu';
    },

    toggleAssistantExpanded() {
      const context = getContext();
      context.isAssistantExpanded = !context.isAssistantExpanded;
    },

    cycleReaderTheme() {
      const context = getContext();
      const next =
        (READER_THEMES.indexOf(context.readerTheme) + 1) % READER_THEMES.length;
      context.readerTheme = READER_THEMES[next];
      saveReaderPrefs(context);
    },

    cycleReaderTextSize() {
      const context = getContext();
      const next =
        (READER_TEXT_SIZES.indexOf(context.readerTextSize) + 1) %
        READER_TEXT_SIZES.length;
      context.readerTextSize = READER_TEXT_SIZES[next];
      saveReaderPrefs(context);
    },

    *copyAnswer() {
      const context = getContext();
      const answer = String(context.codeAnswer || '').trim();

      if (!answer) {
        return;
      }

      try {
        yield navigator.clipboard.writeText(answer);
        context.isAnswerCopied = true;
        yield new Promise((resolve) => setTimeout(resolve, 1800));
      } catch (error) {
        // Clipboard access can be blocked; the answer stays selectable.
      } finally {
        context.isAnswerCopied = false;
      }
    },

    *showAskCode() {
      const context = getContext();
      applyReaderPrefs(context);
      context.aiAssistantOpen = true;
      context.aiAssistantView = 'ask';
      context.isAskingCode = true;
      context.codeQuestionError = '';

      yield* loadSuggestedQuestions(context);
    },

    toggleOpen() {
      const context = getContext();
      context.isOpen = !context.isOpen;
      context.toggleText = context.isOpen
        ? context.closeText
        : context.openText;
    },

    *toggleComplete() {
      const context = getContext();

      context.isComplete = !context.isComplete;
      context.completeText = context.isComplete
        ? '✓'
        : 'Mark as complete';

      state.tasks = {
        ...state.tasks,
        [context.id]: context.isComplete,
      };

      recordAnalyticsEvent(
        ANALYTICS_EVENTS.MARK_COMPLETE,
        context,
        { status: context.isComplete }
      );

      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(state.tasks));
      } catch (err) {
        // Local storage is optional.
      }

      try {
        yield fetch(
          pluginRestUrl('toggle-complete'),
          {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': window.wpApiSettings?.nonce || '',
            },
            body: JSON.stringify({
              block_id: context.id,
              status: context.isComplete,
            }),
          }
        );
      } catch (err) {
        // Local completion remains available.
      }
    },

    explainCode() {
      const context = getContext();

      recordAnalyticsEvent(ANALYTICS_EVENTS.EXPLAIN_CODE, context);
      context.aiAssistantOpen = true;
      context.aiAssistantView = 'explain';
      context.isExplaining = true;
      context.isAnalyzingExplanation = false;
      context.explanationError = '';

      if (!context.explanationItems?.length) {
        context.explanationError =
          'No stored explanation is available for this code example yet.';
      }
    },

    explainLine() {
      const context = getContext();

      if (!context.selectedLineNumber || !context.selectedLineText) {
        context.lineExplanationError = 'Select a line of code first.';
        return;
      }

      const selectedLineNumber = Number(context.selectedLineNumber);
      recordAnalyticsEvent(
        ANALYTICS_EVENTS.EXPLAIN_LINE,
        context,
        { lineNumber: selectedLineNumber }
      );

      context.aiAssistantOpen = true;
      context.aiAssistantView = 'explain-line';
      context.isExplainingLine = true;
      context.isAnalyzingLine = false;
      context.lineExplanationError = '';

      let stored = '';
      let storedLineExplanations = context.generatedLineExplanations || {};

      if (typeof context.generatedLineExplanationsJson === 'string') {
        try {
          storedLineExplanations = JSON.parse(
            context.generatedLineExplanationsJson || '{}'
          );
        } catch (error) {
          storedLineExplanations = context.generatedLineExplanations || {};
        }
      }

      const lineKey = String(selectedLineNumber);
      stored =
        storedLineExplanations?.[lineKey] ??
        storedLineExplanations?.[selectedLineNumber] ??
        '';

      context.lineExplanation =
        typeof stored === 'string' ? stored.trim() : '';

      if (!context.lineExplanation) {
        context.lineExplanationError =
          'No stored explanation is available for this line yet.';
      }
    },

    handleCodeQuestionInput(event) {
      const context = getContext();
      context.codeQuestion = event.target.value;
      context.codeQuestionError = '';
    },

    *toggleAskCode() {
      const context = getContext();
      context.aiAssistantOpen = true;
      context.aiAssistantView = 'ask';
      context.isAskingCode = true;
      context.codeQuestionError = '';

      yield* loadSuggestedQuestions(context);
    },

    *submitCodeQuestion() {
      const context = getContext();
      const question = (context.codeQuestion || '').trim();

      if (!question) {
        context.codeQuestionError = 'Enter a question about this code first.';
        return;
      }

      yield* askCodeQuestion(context, question);
    },

    *askSuggestedQuestion(event) {
      const context = getContext();

      // Read the text from the button itself so this works the same inside
      // the repeated template as it does anywhere else.
      const button = event?.currentTarget || getElement()?.ref;
      const question = (button?.textContent || '').trim();

      if (!question || context.isSubmittingQuestion) {
        return;
      }

      context.codeQuestion = question;

      yield* askCodeQuestion(context, question, 'suggested');
    },

    generateUnderstandingCheck() {
      const context = getContext();

      context.aiAssistantOpen = true;
      context.aiAssistantView = 'check';
      context.isCheckingUnderstanding = true;
      context.isGeneratingCheck = false;
      context.checkError = '';

      if (!context.checkQuestion || context.checkOptions?.length !== 3) {
        context.checkError =
          'No stored knowledge check is available for this code example yet.';
      }
    },

    selectCheckAnswer(event) {
      const context = getContext();

      if (context.hasAnsweredCheck) {
        return;
      }

      const answerIndex = Number(event.currentTarget.dataset.answerIndex);

      if (
        !Number.isInteger(answerIndex) ||
        answerIndex < 0 ||
        answerIndex >= context.checkOptions.length
      ) {
        return;
      }

      context.selectedCheckAnswer = answerIndex;
      context.hasAnsweredCheck = true;
      context.isCheckCorrect = answerIndex === context.checkCorrectAnswer;

      recordAnalyticsEvent(
        ANALYTICS_EVENTS.KNOWLEDGE_CHECK,
        context,
        {
          correct: context.isCheckCorrect,
          selectedAnswer: answerIndex,
          correctAnswer: context.checkCorrectAnswer,
        }
      );
    },

    async copyToClipboard() {
      const context = getContext();
      const cleanedText = (context.rawCodeText || '').trim();

      if (!cleanedText) {
        return;
      }

      try {
        if (navigator.clipboard && window.isSecureContext) {
          await navigator.clipboard.writeText(cleanedText);
        } else {
          const textarea = document.createElement('textarea');
          textarea.value = cleanedText;
          textarea.style.position = 'fixed';
          textarea.style.opacity = '0';
          document.body.appendChild(textarea);
          textarea.focus();
          textarea.select();
          document.execCommand('copy');
          document.body.removeChild(textarea);
        }

        context.isCopied = true;
        recordAnalyticsEvent(
          ANALYTICS_EVENTS.COPY_CODE,
          context
        );
        setTimeout(() => {
          context.isCopied = false;
        }, 2000);
      } catch (err) {
        console.error('[Intelligent Code Assistant] Failed to copy code.', err);
      }
    },
  },

  callbacks: {
    initShared() {
      if (state._storageLoaded) {
        return;
      }

      try {
        const storedTasks = localStorage.getItem(STORAGE_KEY);
        state.tasks = storedTasks ? JSON.parse(storedTasks) : {};
      } catch (err) {
        state.tasks = {};
      }

      state._storageLoaded = true;
    },

    initTask() {
      const context = getContext();

      if (!context.id) {
        return;
      }

      if (!state._storageLoaded) {
        try {
          const storedTasks = localStorage.getItem(STORAGE_KEY);
          state.tasks = storedTasks ? JSON.parse(storedTasks) : {};
        } catch (err) {
          state.tasks = {};
        }
        state._storageLoaded = true;
      }

      if (!state.registeredIds.includes(context.id)) {
        state.registeredIds = [...state.registeredIds, context.id];
      }

      context.isComplete = state.tasks[context.id] ?? false;
      context.isCopied = false;
      context.aiAssistantOpen = false;
      context.aiAssistantView = 'menu';

      context.isExplaining = false;
      context.isAnalyzingExplanation = false;
      context.explanationText = context.explanationText || '';
      context.explanationItems = context.explanationItems || [];
      context.explanationError = '';

      context.selectedLineNumber = 0;
      context.selectedLineText = '';
      context.isExplainingLine = false;
      context.isAnalyzingLine = false;
      context.lineExplanation = '';
      context.lineExplanationError = '';
      context.generatedLineExplanations = context.generatedLineExplanations || {};

      context.isAskingCode = false;
      context.isSubmittingQuestion = false;
      context.codeQuestion = '';
      context.codeAnswer = '';
      context.codeQuestionError = '';

      context.isCheckingUnderstanding = false;
      context.isGeneratingCheck = false;
      context.checkQuestion = context.checkQuestion || '';
      context.checkOptions = context.checkOptions || [];
      context.checkOption0 = context.checkOption0 || '';
      context.checkOption1 = context.checkOption1 || '';
      context.checkOption2 = context.checkOption2 || '';
      context.checkCorrectAnswer = Number.isInteger(context.checkCorrectAnswer)
        ? context.checkCorrectAnswer
        : null;
      context.checkExplanation = context.checkExplanation || '';
      context.selectedCheckAnswer = null;
      context.hasAnsweredCheck = false;
      context.isCheckCorrect = false;
      context.checkError = '';

      context.completeText = context.isComplete ? '✓' : 'Mark as complete';

      if (context.highlightLines) {
        const targetLines = new Set();

        context.highlightLines.split(',').forEach((range) => {
          const parts = range
            .split('-')
            .map((num) => parseInt(num.trim(), 10));

          if (
            parts.length === 2 &&
            !Number.isNaN(parts[0]) &&
            !Number.isNaN(parts[1])
          ) {
            const start = Math.min(parts[0], parts[1]);
            const end = Math.max(parts[0], parts[1]);
            for (let i = start; i <= end; i += 1) {
              targetLines.add(i);
            }
          } else if (
            parts.length === 1 &&
            !Number.isNaN(parts[0])
          ) {
            targetLines.add(parts[0]);
          }
        });

        context.highlightedNumbers = Array.from(targetLines);
      } else {
        context.highlightedNumbers = [];
      }

      const { ref: blockElement } = getElement();

      const panel = blockElement?.querySelector('.panel-content');

      if (!panel || panel.dataset.lineSelectionBound) {
        return;
      }

      panel.dataset.lineSelectionBound = 'true';
      panel.setAttribute(
        'aria-label',
        context.aiAssistantEnabled
          ? 'Code. Select a line to view its explanation.'
          : 'Code.'
      );

      const selectLine = (lineElement) => {
        const lineNumber = Number(lineElement.dataset.lineNumber);

        if (!lineNumber || Number.isNaN(lineNumber)) {
          return;
        }

        const lines = (context.rawCodeText || '').split('\n');
        context.selectedLineNumber = lineNumber;
        context.selectedLineText = lines[lineNumber - 1] || '';
        context.isExplainingLine = false;
        context.isAnalyzingLine = false;
        context.lineExplanation = '';
        context.lineExplanationError = '';

        panel.querySelectorAll('.code-line').forEach((line) => {
          line.classList.remove('is-selected');
          line.removeAttribute('aria-current');
        });

        lineElement.classList.add('is-selected');
        lineElement.setAttribute('aria-current', 'true');
      };

      panel.addEventListener('click', (event) => {
        const lineElement = event.target.closest('.code-line');
        if (!lineElement || !panel.contains(lineElement)) {
          return;
        }
        selectLine(lineElement);
      });

      panel.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') {
          return;
        }

        const lineElement = event.target.closest('.code-line');
        if (!lineElement || !panel.contains(lineElement)) {
          return;
        }

        event.preventDefault();
        selectLine(lineElement);
      });
    },
  },
});

/**
 * Give each rendered AI Assistant button a deterministic one-shot entrance.
 * Web Animations applies the motion directly to the element, avoiding any
 * dependency on an animation class or CSS keyframe being activated.
 */
function bindAssistantAttention() {
  if (typeof document === 'undefined') {
    return;
  }

  document.querySelectorAll('.ai-assistant-attention').forEach((attentionWrapper) => {
    if (attentionWrapper.dataset.attentionBound) {
      return;
    }

    attentionWrapper.dataset.attentionBound = 'true';
    const button = attentionWrapper.querySelector('.ai-assistant-button');

    if (!button) {
      return;
    }

    const playAttention = () => {
      if (
        window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ||
        typeof attentionWrapper.animate !== 'function'
      ) {
        return;
      }

      attentionWrapper.animate(
        [
          { transform: 'translateY(0) scale(1)', opacity: 1, offset: 0 },
          { transform: 'translateY(12px) scale(1.04)', opacity: 0.9, offset: 0.16 },
          { transform: 'translateY(0) scale(1)', opacity: 1, offset: 0.34 },
          { transform: 'translateY(5px) scale(1.02)', opacity: 1, offset: 0.48 },
          { transform: 'translateY(0) scale(1)', opacity: 1, offset: 0.64 },
          { transform: 'translateY(0) scale(1)', opacity: 1, offset: 1 },
        ],
        {
          duration: 1800,
          easing: 'cubic-bezier(.22, 1, .36, 1)',
          fill: 'none',
        }
      );

      const sparkle = button.querySelector('span[aria-hidden="true"]');
      if (sparkle && typeof sparkle.animate === 'function') {
        sparkle.animate(
          [
            { transform: 'scale(1) rotate(0deg)', offset: 0 },
            { transform: 'scale(1.5) rotate(20deg)', offset: 0.18 },
            { transform: 'scale(1) rotate(0deg)', offset: 0.36 },
            { transform: 'scale(1.22) rotate(-10deg)', offset: 0.5 },
            { transform: 'scale(1) rotate(0deg)', offset: 0.66 },
            { transform: 'scale(1) rotate(0deg)', offset: 1 },
          ],
          { duration: 1800, easing: 'ease-out', fill: 'none' }
        );
      }
    };

    if (!('IntersectionObserver' in window)) {
      playAttention();
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) {
        return;
      }

      playAttention();
      observer.disconnect();
    }, { threshold: 0.2 });

    observer.observe(attentionWrapper);
  });
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindAssistantAttention, { once: true });
  } else {
    bindAssistantAttention();
  }
}
