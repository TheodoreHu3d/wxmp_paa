// index.js
Page({
  data: {
    h5Url: '',
    loading: true
  },
  onLoad: function() {
    // 获取用户的openid
    this.getUserOpenid();
  },
  getUserOpenid: function() {
    const that = this;
    wx.login({
      success: function(res) {
        if (res.code) {
          // 调用我们刚刚创建的后端接口获取openid
          wx.request({
            url: 'https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/api/get_openid.php',
            method: 'POST',
            data: {
              code: res.code
            },
            success: function(result) {
              if (result.data && result.data.ok && result.data.openid) {
                // 获取openid成功，构建H5页面的URL
                const h5Url = `https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/index.html?openid=${result.data.openid}`;
                that.setData({
                  h5Url: h5Url,
                  loading: false
                });
              } else {
                console.error('获取openid失败:', result.data.error || '未知错误');
                wx.showToast({
                  title: '获取用户信息失败',
                  icon: 'none'
                });
                that.setData({
                  loading: false
                });
              }
            },
            fail: function(error) {
              console.error('请求失败:', error);
              wx.showToast({
                title: '网络请求失败',
                icon: 'none'
              });
              that.setData({
                loading: false
              });
            }
          });
        } else {
          console.error('登录失败:', res.errMsg);
          wx.showToast({
            title: '登录失败',
            icon: 'none'
          });
          that.setData({
            loading: false
          });
        }
      },
      fail: function(error) {
        console.error('登录失败:', error);
        wx.showToast({
          title: '登录失败',
          icon: 'none'
        });
        that.setData({
          loading: false
        });
      }
    });
  }
});
