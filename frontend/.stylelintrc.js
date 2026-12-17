module.exports = {
  extends: [
    'stylelint-config-standard',
    'stylelint-config-prettier',
    'stylelint-config-recommended-vue',
  ],
  defaultSeverity: 'warning',
  overrides: [
    {
      files: ['**/*.less'],
      customSyntax: 'postcss-less',
    },
  ],
  rules: {
    'alpha-value-notation': null,
    'at-rule-no-unknown': [
      true,
      {
        ignoreAtRules: ['plugin'],
      },
    ],
    'color-function-notation': null,
    'color-hex-length': null,
    'comment-empty-line-before': null,
    'font-family-name-quotes': null,
    'no-descending-specificity': null,
    'rule-empty-line-before': null,
    'selector-class-pattern': '^[a-z][a-z0-9]*(?:(?:-|--|__)[a-z0-9]+)*$',
    'selector-not-notation': 'simple',
    'selector-pseudo-class-no-unknown': [
      true,
      {
        ignorePseudoClasses: ['deep', 'global'],
      },
    ],
    'value-keyword-case': null,
  },
};
