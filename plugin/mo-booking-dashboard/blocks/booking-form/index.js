(function (blocks, element, blockEditor, components) {
  var el = element.createElement;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var TextControl = components.TextControl;

  blocks.registerBlockType('mo-booking/booking-form', {
    edit: function (props) {
      return el(
        element.Fragment,
        null,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: 'Booking Form', initialOpen: true },
            el(TextControl, {
              label: 'Preselected service ID (0 = none)',
              type: 'number',
              value: props.attributes.serviceId || 0,
              onChange: function (value) {
                props.setAttributes({ serviceId: parseInt(value, 10) || 0 });
              }
            })
          )
        ),
        el(
          'div',
          { className: 'mo-booking-block-placeholder' },
          el('strong', null, 'MO Booking Form'),
          el('p', null, 'The live booking form is rendered on the frontend with availability checks.')
        )
      );
    },
    save: function () {
      return null;
    }
  });
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components);
